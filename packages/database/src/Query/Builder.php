<?php

declare(strict_types=1);

namespace Exora\Database\Query;

use Closure;
use Exora\Database\Connection;
use InvalidArgumentException;

/**
 * Fluent SQL query builder. Always uses PDO prepared statements for values and
 * validates every identifier that comes from user input.
 */
class Builder
{
    public const OPERATORS = ['=', '<', '>', '<=', '>=', '<>', '!=', 'like', 'not like'];

    public ?string $from = null;

    /** @var list<string|Expression>|null */
    public ?array $columns = null;

    public bool $distinct = false;

    /** Whether "from" is a subquery already written as SQL. */
    public bool $rawFrom = false;

    /** @var list<array{table: string, alias?: string|null, first: string, operator: string, second: string, type: string}> */
    public array $joins = [];

    /** @var list<array<string, mixed>> */
    public array $wheres = [];

    /** @var list<string|Expression> */
    public array $groups = [];

    /** @var list<array{column: string|Expression, operator: string, value: mixed, boolean: string}> */
    public array $havings = [];

    /** @var list<array{column: string|Expression, direction: string}> */
    public array $orders = [];

    /**
     * A condition that no orWhere() may escape: the soft-delete filter of a
     * model query. It takes no bindings.
     *
     * @var array<string, mixed>|null
     */
    public ?array $scope = null;

    public ?string $lock = null;

    public ?int $limit = null;

    public ?int $offset = null;

    /** @var array<string, list<mixed>> */
    public array $bindings = [
        'select' => [],
        'from' => [],
        'join' => [],
        'where' => [],
        'groupBy' => [],
        'having' => [],
        'union' => [],
        'order' => [],
    ];

    /** @var list<array{query: Builder, all: bool}> */
    public array $unions = [];

    /** @var list<string>|null whitelist of columns allowed for user-supplied identifiers */
    public ?array $allowedColumns = null;

    public Grammar $grammar;

    public function __construct(
        public Connection $connection,
        ?Grammar $grammar = null,
        ?string $table = null,
    ) {
        $this->connection = $connection;
        $this->grammar = $grammar ?? $connection->getQueryGrammar();

        if ($table !== null) {
            $this->from($table);
        }
    }

    // ---------------------------------------------------------------------
    // Select / from
    // ---------------------------------------------------------------------

    /**
     * select('name', 'email') and select(['name', 'email']) are the same.
     *
     * @param list<string|Expression>|string|Expression ...$columns
     */
    public function select(array|string|Expression ...$columns): static
    {
        $this->columns = [];
        // The values of an earlier selectRaw() go with it.
        $this->bindings['select'] = [];

        foreach ($columns === [] ? ['*'] : $columns as $given) {
            foreach (is_array($given) ? $given : [$given] as $column) {
                $this->columns[] = $this->resolveColumn($column);
            }
        }

        return $this;
    }

    /**
     * @param list<mixed> $bindings
     */
    public function selectRaw(string $expression, array $bindings = []): static
    {
        // Not "*" as well: MySQL refuses it next to sum() and count().
        $this->columns ??= [];
        $this->columns[] = new Expression($expression);
        $this->addBindings('select', $bindings);

        return $this;
    }

    /**
     * @param string|Expression $table
     */
    public function from(string|Expression $table, ?string $as = null): static
    {
        if ($table instanceof Expression) {
            $this->from = $table->getValue();
        } else {
            $this->grammar->assertIdentifier($table);
            $this->from = $as !== null ? $table . ' as ' . $as : $table;
        }

        return $this;
    }

    public function distinct(): static
    {
        $this->distinct = true;

        return $this;
    }

    /**
     * Restrict the columns that may appear in user-supplied filters/order clauses.
     *
     * @param list<string> $columns
     */
    public function allowColumns(array $columns): static
    {
        $this->allowedColumns = array_values($columns);

        return $this;
    }

    // ---------------------------------------------------------------------
    // Joins
    // ---------------------------------------------------------------------

    public function join(string $table, string $first, string $operator, string $second, ?string $alias = null): static
    {
        return $this->joinClause('inner', $table, $first, $operator, $second, $alias);
    }

    public function leftJoin(string $table, string $first, string $operator, string $second, ?string $alias = null): static
    {
        return $this->joinClause('left', $table, $first, $operator, $second, $alias);
    }

    public function rightJoin(string $table, string $first, string $operator, string $second, ?string $alias = null): static
    {
        return $this->joinClause('right', $table, $first, $operator, $second, $alias);
    }

    protected function joinClause(string $type, string $table, string $first, string $operator, string $second, ?string $alias): static
    {
        $this->assertColumn($first);
        $this->assertColumn($second);
        $this->assertOperator($operator);

        $this->joins[] = [
            'type' => $type,
            'table' => $table,
            'alias' => $alias,
            'first' => $first,
            'operator' => $operator,
            'second' => $second,
        ];

        return $this;
    }

    // ---------------------------------------------------------------------
    // Wheres
    // ---------------------------------------------------------------------

    /**
     * @param string|Closure|array<string, mixed>|Expression $column
     */
    public function where(string|Closure|array|Expression $column, mixed $operator = null, mixed $value = null, string $boolean = 'and'): static
    {
        if ($column instanceof Closure) {
            return $this->whereNested($column, $boolean);
        }

        if (is_array($column)) {
            foreach ($column as $key => $val) {
                $this->where((string) $key, '=', $val, $boolean);
            }

            return $this;
        }

        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        $this->assertColumn($column);
        $operator = (string) $operator;
        $this->assertOperator($operator);

        // In SQL nothing equals null, so "= null" would never match.
        if ($value === null && !$column instanceof Expression && in_array($operator, ['=', '!=', '<>'], true)) {
            return $this->whereNull($column, $boolean, $operator !== '=');
        }

        $this->wheres[] = [
            'type' => 'Basic',
            'column' => $column,
            'operator' => $operator,
            'value' => $value,
            'boolean' => $boolean,
        ];

        if (!$value instanceof Expression) {
            $this->addBinding('where', $value);
        }

        return $this;
    }

    /**
     * @param string|Closure|array<string, mixed>|Expression $column
     */
    public function orWhere(string|Closure|array|Expression $column, mixed $operator = null, mixed $value = null): static
    {
        if (func_num_args() === 2) {
            return $this->where($column, '=', $operator, 'or');
        }

        return $this->where($column, $operator, $value, 'or');
    }

    /**
     * Puts the conditions so far in parentheses, so that one added next holds
     * for all of them.
     */
    public function groupWheres(): static
    {
        if ($this->grammar->hasAlternatives($this->wheres)) {
            $group = $this->child();
            $group->wheres = $this->wheres;
            $this->wheres = [['type' => 'Nested', 'query' => $group, 'boolean' => 'and']];
        }

        return $this;
    }

    /**
     * Keep the selected rows until the transaction ends. SQLite has no row
     * locks and ignores this.
     */
    public function lockForUpdate(bool $skipLocked = false): static
    {
        $this->lock = $this->grammar->compileLock($skipLocked);

        return $this;
    }

    /**
     * An empty query on the same table, for conditions in parentheses.
     */
    private function child(): self
    {
        $child = new self($this->connection, $this->grammar);
        $child->from = $this->from;

        return $child;
    }

    protected function whereNested(Closure $callback, string $boolean): static
    {
        $nested = $this->child();
        $nested->allowedColumns = $this->allowedColumns;

        $callback($nested);

        if ($nested->wheres === []) {
            return $this;
        }

        $this->wheres[] = [
            'type' => 'Nested',
            'query' => $nested,
            'boolean' => $boolean,
        ];

        $this->addBindings('where', $nested->bindings['where']);

        return $this;
    }

    /**
     * @param array<int|string, mixed> $values
     */
    public function whereIn(string $column, array $values, string $boolean = 'and', bool $not = false): static
    {
        $this->assertColumn($column);

        $this->wheres[] = [
            'type' => $not ? 'NotIn' : 'In',
            'column' => $column,
            'values' => array_values($values),
            'boolean' => $boolean,
        ];

        $this->addBindings('where', array_values($values));

        return $this;
    }

    /**
     * @param array<int|string, mixed> $values
     */
    public function whereNotIn(string $column, array $values, string $boolean = 'and'): static
    {
        return $this->whereIn($column, $values, $boolean, true);
    }

    /**
     * @param array<int|string, mixed> $values
     */
    public function orWhereIn(string $column, array $values): static
    {
        return $this->whereIn($column, $values, 'or');
    }

    public function whereNull(string $column, string $boolean = 'and', bool $not = false): static
    {
        $this->assertColumn($column);

        $this->wheres[] = [
            'type' => $not ? 'NotNull' : 'Null',
            'column' => $column,
            'boolean' => $boolean,
        ];

        return $this;
    }

    public function whereNotNull(string $column, string $boolean = 'and'): static
    {
        return $this->whereNull($column, $boolean, true);
    }

    public function orWhereNull(string $column): static
    {
        return $this->whereNull($column, 'or');
    }

    public function orWhereNotNull(string $column): static
    {
        return $this->whereNull($column, 'or', true);
    }

    public function whereBetween(string $column, mixed $min, mixed $max = null, string $boolean = 'and'): static
    {
        // Also as [min, max].
        if (func_num_args() === 2 && is_array($min) && count($min) === 2) {
            [$min, $max] = array_values($min);
        } elseif (func_num_args() < 3) {
            throw new InvalidArgumentException('whereBetween() needs two values: (column, min, max) or (column, [min, max]).');
        }

        $this->assertColumn($column);

        $this->wheres[] = [
            'type' => 'Between',
            'column' => $column,
            'values' => [$min, $max],
            'boolean' => $boolean,
        ];

        $this->addBindings('where', [$min, $max]);

        return $this;
    }

    /**
     * Apply more to the query only when the condition is truthy.
     *
     * @param (\Closure(static, mixed): mixed) $then
     * @param (\Closure(static, mixed): mixed)|null $otherwise
     */
    public function when(mixed $condition, Closure $then, ?Closure $otherwise = null): static
    {
        if ($condition) {
            $then($this, $condition);
        } elseif ($otherwise !== null) {
            $otherwise($this, $condition);
        }

        return $this;
    }

    /**
     * Rows for which the subquery finds something.
     *
     * @param Closure(Builder): mixed|Builder $query
     */
    public function whereExists(Closure|Builder $query, string $boolean = 'and', bool $not = false): static
    {
        if ($query instanceof Closure) {
            $sub = new self($this->connection, $this->grammar);
            $query($sub);
        } else {
            $sub = $query;
        }

        $this->wheres[] = ['type' => $not ? 'NotExists' : 'Exists', 'query' => $sub, 'boolean' => $boolean];
        $this->addBindings('where', $sub->getBindings());

        return $this;
    }

    /**
     * @param Closure(Builder): mixed|Builder $query
     */
    public function whereNotExists(Closure|Builder $query, string $boolean = 'and'): static
    {
        return $this->whereExists($query, $boolean, true);
    }

    /**
     * @param Closure(Builder): mixed|Builder $query
     */
    public function orWhereExists(Closure|Builder $query): static
    {
        return $this->whereExists($query, 'or');
    }

    /**
     * Add the rows of another query. orderBy() and limit() of this one then
     * apply to the whole; the other one must have neither.
     *
     * @param Closure(Builder): mixed|Builder $query
     */
    public function union(Closure|Builder $query, bool $all = false): static
    {
        if ($query instanceof Closure) {
            $sub = new self($this->connection, $this->grammar);
            $query($sub);
        } else {
            $sub = $query;
        }

        $this->unions[] = ['query' => $sub, 'all' => $all];
        $this->addBindings('union', $sub->getBindings());

        return $this;
    }

    /**
     * @param Closure(Builder): mixed|Builder $query
     */
    public function unionAll(Closure|Builder $query): static
    {
        return $this->union($query, true);
    }

    /**
     * Insert, leaving out rows that would break a unique key.
     *
     * @param array<mixed> $values one row, or a list of rows
     *
     * @return int how many were inserted
     */
    public function insertOrIgnore(array $values): int
    {
        if ($values === []) {
            return 0;
        }

        return $this->inBatches($this->rows($values), fn (array $batch): int => $this->connection->affectingStatement($this->grammar->compileInsertOrIgnore($this, $batch), $this->flatten($batch)));
    }

    /**
     * Insert; where the unique columns already exist, update instead.
     *
     * @param array<mixed>        $values   one row, or a list of rows
     * @param string|list<string> $uniqueBy columns of a primary or unique key
     * @param list<string>|null   $update   columns to overwrite; all the others when null
     */
    public function upsert(array $values, string|array $uniqueBy, ?array $update = null): int
    {
        if ($values === []) {
            return 0;
        }

        $rows = $this->rows($values);
        $uniqueBy = (array) $uniqueBy;
        $update ??= array_values(array_diff(array_map('strval', array_keys($rows[0])), $uniqueBy));

        if ($update === []) {
            return $this->insertOrIgnore($rows);
        }

        foreach ([...$uniqueBy, ...$update] as $column) {
            $this->assertColumn($column);
        }

        return $this->inBatches($rows, fn (array $batch): int => $this->connection->affectingStatement($this->grammar->compileUpsert($this, $batch, $uniqueBy, $update), $this->flatten($batch)));
    }

    /**
     * Update the row that matches $attributes, or insert it.
     *
     * @param array<string, mixed> $attributes
     * @param array<string, mixed> $values
     */
    public function updateOrInsert(array $attributes, array $values = []): bool
    {
        $match = (clone $this)->where($attributes);

        if (!$match->exists()) {
            return $this->insert($attributes + $values);
        }

        return $values === [] || $match->update($values) >= 0;
    }

    /**
     * One row or many, as a list with the columns of the first one in order.
     *
     * @param array<mixed> $values
     *
     * @return non-empty-list<array<string, mixed>>
     */
    private function rows(array $values): array
    {
        /** @var non-empty-list<array<string, mixed>> $given */
        $given = array_is_list($values) && is_array($values[0] ?? null) ? $values : [$values];
        $rows = [];

        foreach ($given as $number => $row) {
            $ordered = [];

            foreach (array_keys($given[0]) as $column) {
                if (!array_key_exists($column, $row)) {
                    throw new InvalidArgumentException("Row [{$number}] of the insert has no column [{$column}].");
                }

                $ordered[$column] = $row[$column];
            }

            if (count($row) !== count($ordered)) {
                throw new InvalidArgumentException("Row [{$number}] of the insert has columns the first row does not.");
            }

            $rows[] = $ordered;
        }

        return $rows;
    }

    /**
     * Send rows in as many statements as their values need, all or nothing.
     *
     * @param non-empty-list<array<string, mixed>>                $rows
     * @param \Closure(non-empty-list<array<string, mixed>>): int $send
     */
    private function inBatches(array $rows, \Closure $send): int
    {
        // Within the value limit of SQLite, MySQL, and PostgreSQL.
        $batches = array_chunk($rows, max(1, intdiv(30_000, max(1, count($rows[0])))));

        if (count($batches) === 1) {
            return $send($batches[0]);
        }

        return $this->connection->transaction(fn (): int => array_sum(array_map($send, $batches)));
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<mixed>
     */
    private function flatten(array $rows): array
    {
        $values = [];

        foreach ($rows as $row) {
            array_push($values, ...array_values($row));
        }

        return $values;
    }

    public function whereColumn(string $first, string $operator, ?string $second = null, string $boolean = 'and'): static
    {
        // whereColumn('paid', 'total') compares for equality.
        if ($second === null) {
            [$operator, $second] = ['=', $operator];
        }

        $this->assertColumn($first);
        $this->assertColumn($second);
        $this->assertOperator($operator);

        $this->wheres[] = [
            'type' => 'Column',
            'first' => $first,
            'operator' => $operator,
            'second' => $second,
            'boolean' => $boolean,
        ];

        return $this;
    }

    /**
     * The column holds the text, whatever the letter case, on every database.
     * "%" and "_" in the text match as themselves.
     */
    public function whereContains(string $column, string $text, string $boolean = 'and'): static
    {
        $this->assertColumn($column);
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($text)) . '%';

        return $this->whereRaw('lower(' . $this->grammar->wrap($column) . ") like ? escape '!'", [$like], $boolean);
    }

    public function orWhereContains(string $column, string $text): static
    {
        return $this->whereContains($column, $text, 'or');
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public function whereRaw(string $sql, array $bindings = [], string $boolean = 'and'): static
    {
        $this->wheres[] = [
            'type' => 'Raw',
            'sql' => $sql,
            'boolean' => $boolean,
        ];

        $this->addBindings('where', $bindings);

        return $this;
    }

    /**
     * @param array<int|string, mixed> $bindings
     */
    public function orWhereRaw(string $sql, array $bindings = []): static
    {
        return $this->whereRaw($sql, $bindings, 'or');
    }

    // ---------------------------------------------------------------------
    // Group / having / order / limit
    // ---------------------------------------------------------------------

    /**
     * @param string|Expression ...$columns
     */
    public function groupBy(string|Expression ...$columns): static
    {
        foreach ($columns as $column) {
            $this->groups[] = $this->resolveColumn($column);
        }

        return $this;
    }

    public function having(string|Expression $column, string $operator, mixed $value, string $boolean = 'and'): static
    {
        if (!$column instanceof Expression) {
            $this->assertColumn($column);
        }

        $this->assertOperator($operator);

        $this->havings[] = [
            'column' => $column,
            'operator' => $operator,
            'value' => $value,
            'boolean' => $boolean,
        ];

        $this->addBinding('having', $value);

        return $this;
    }

    public function orderBy(string $column, string $direction = 'asc'): static
    {
        $this->assertColumn($column);

        $direction = strtolower($direction);
        if (!in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException("Invalid order direction [{$direction}].");
        }

        $this->orders[] = ['column' => $column, 'direction' => $direction];

        return $this;
    }

    /**
     * SQL as written; never put input into it, pass it as bindings.
     *
     * @param list<mixed> $bindings
     */
    public function orderByRaw(string $sql, array $bindings = []): static
    {
        $this->orders[] = ['column' => new Expression($sql), 'direction' => ''];
        $this->addBindings('order', $bindings);

        return $this;
    }

    /**
     * @param list<mixed> $bindings
     */
    public function havingRaw(string $sql, array $bindings = [], string $boolean = 'and'): static
    {
        $this->havings[] = ['column' => new Expression($sql), 'operator' => '', 'value' => null, 'boolean' => $boolean];
        $this->addBindings('having', $bindings);

        return $this;
    }

    /**
     * A subquery as one column.
     *
     * @param Closure(Builder): mixed|Builder $query
     */
    public function selectSub(Closure|Builder $query, string $as): static
    {
        $sub = $this->subquery($query);
        $this->grammar->assertIdentifier($as);
        $this->columns ??= ['*'];

        return $this->selectRaw('(' . $sub->toSql() . ') as ' . $this->grammar->wrap($as), $sub->getBindings());
    }

    /**
     * Select from the rows of a subquery.
     *
     * @param Closure(Builder): mixed|Builder $query
     */
    public function fromSub(Closure|Builder $query, string $as): static
    {
        $sub = $this->subquery($query);
        $this->grammar->assertIdentifier($as);
        $this->from = '(' . $sub->toSql() . ') as ' . $this->grammar->wrap($as);
        $this->rawFrom = true;
        $this->bindings['from'] = $sub->getBindings();

        return $this;
    }

    /**
     * @param Closure(Builder): mixed|Builder $query
     */
    private function subquery(Closure|Builder $query): Builder
    {
        if ($query instanceof Builder) {
            return $query;
        }

        $sub = new self($this->connection, $this->grammar);
        $query($sub);

        return $sub;
    }

    /**
     * The day of a date or time column: whereDate('created_at', '2026-01-31').
     */
    public function whereDate(string $column, mixed $operator, mixed $value = null, string $boolean = 'and'): static
    {
        return $this->whereDatePart('date', $column, func_num_args() === 2 ? '=' : (string) $operator, func_num_args() === 2 ? $operator : $value, $boolean);
    }

    public function whereMonth(string $column, mixed $operator, mixed $value = null, string $boolean = 'and'): static
    {
        return $this->whereDatePart('month', $column, func_num_args() === 2 ? '=' : (string) $operator, (int) (func_num_args() === 2 ? $operator : $value), $boolean);
    }

    public function whereYear(string $column, mixed $operator, mixed $value = null, string $boolean = 'and'): static
    {
        return $this->whereDatePart('year', $column, func_num_args() === 2 ? '=' : (string) $operator, (int) (func_num_args() === 2 ? $operator : $value), $boolean);
    }

    private function whereDatePart(string $part, string $column, string $operator, mixed $value, string $boolean): static
    {
        $this->assertColumn($column);
        $this->assertOperator($operator);

        if ($value instanceof \DateTimeInterface) {
            $value = $value->format('Y-m-d');
        }

        $this->wheres[] = ['type' => 'DatePart', 'part' => $part, 'column' => $column, 'operator' => $operator, 'value' => $value, 'boolean' => $boolean];
        $this->addBinding('where', $value);

        return $this;
    }

    public function orderByDesc(string $column): static
    {
        return $this->orderBy($column, 'desc');
    }

    public function latest(string $column = 'created_at'): static
    {
        return $this->orderBy($column, 'desc');
    }

    public function oldest(string $column = 'created_at'): static
    {
        return $this->orderBy($column, 'asc');
    }

    public function reorder(?string $column = null, string $direction = 'asc'): static
    {
        $this->orders = [];

        return $column !== null ? $this->orderBy($column, $direction) : $this;
    }

    public function limit(int $limit): static
    {
        $this->limit = max(0, $limit);

        return $this;
    }

    public function offset(int $offset): static
    {
        $this->offset = max(0, $offset);

        return $this;
    }

    public function take(int $limit): static
    {
        return $this->limit($limit);
    }

    public function skip(int $offset): static
    {
        return $this->offset($offset);
    }

    public function forPage(int $page, int $perPage = 15): static
    {
        // A page from the address bar must not overflow the offset.
        $page = max(1, min($page, intdiv(PHP_INT_MAX, max(1, $perPage))));

        return $this->limit($perPage)->offset(($page - 1) * $perPage);
    }

    // ---------------------------------------------------------------------
    // Reads
    // ---------------------------------------------------------------------

    /**
     * @return list<array<string, mixed>>
     */
    public function get(): array
    {
        $this->columns ??= ['*'];

        return $this->connection->select($this->toSql(), $this->getBindings());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function first(): ?array
    {
        $query = (clone $this)->limit(1);

        return $query->get()[0] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int|string $id, string $column = 'id'): ?array
    {
        return (clone $this)->where($column, '=', $id)->first();
    }

    public function value(string $column): mixed
    {
        $row = (clone $this)->select([$column])->first();

        if ($row === null) {
            return null;
        }

        return array_values($row)[0] ?? null;
    }

    /**
     * @return array<int|string, mixed>
     */
    public function pluck(string $column, ?string $key = null): array
    {
        $columns = $key !== null ? [$column, $key] : [$column];
        $rows = (clone $this)->select($columns)->get();

        $result = [];
        $columnName = $this->baseName($column);

        if ($key === null) {
            foreach ($rows as $row) {
                $result[] = $row[$columnName] ?? null;
            }

            return $result;
        }

        $keyName = $this->baseName($key);

        foreach ($rows as $row) {
            $result[$row[$keyName] ?? ''] = $row[$columnName] ?? null;
        }

        return $result;
    }

    public function count(string $column = '*'): int
    {
        return (int) $this->aggregate('count', $column);
    }

    public function sum(string $column): int|float
    {
        $result = $this->aggregate('sum', $column);

        return is_numeric($result) ? $result + 0 : 0;
    }

    public function avg(string $column): float
    {
        $result = $this->aggregate('avg', $column);

        return is_numeric($result) ? (float) $result : 0.0;
    }

    public function min(string $column): mixed
    {
        return $this->aggregate('min', $column);
    }

    public function max(string $column): mixed
    {
        return $this->aggregate('max', $column);
    }

    public function aggregate(string $function, string $column = '*'): mixed
    {
        $function = strtolower($function);

        if (!in_array($function, ['count', 'sum', 'avg', 'min', 'max'], true)) {
            throw new InvalidArgumentException("Unsupported aggregate function [{$function}].");
        }

        if ($column !== '*') {
            $this->assertColumn($column);
        }

        // Counting groups or distinct rows needs the query itself inside.
        if ($this->unions !== [] && $function !== 'count') {
            throw new InvalidArgumentException("{$function}() cannot be used on a union.");
        }

        if ($function === 'count' && ($this->unions !== [] || $this->groups !== [] || ($this->distinct && $column === '*'))) {
            $inner = clone $this;
            $inner->orders = [];
            $inner->bindings['order'] = [];
            $inner->limit = $inner->offset = null;
            $inner->columns ??= $this->groups !== [] ? $this->groups : ['*'];

            $sql = $this->grammar->compileCountOf($inner);
            $bindings = $inner->getBindings();
        } else {
            $sql = $this->grammar->compileAggregate($this, $function, $column);
            // The selected columns are not part of an aggregate, nor are their bindings.
            $bindings = [];

            foreach (['from', 'join', 'where', 'groupBy', 'having'] as $type) {
                array_push($bindings, ...$this->bindings[$type]);
            }
        }

        $row = $this->connection->selectOne($sql, $bindings);

        if ($row === null) {
            return null;
        }

        return array_values($row)[0] ?? null;
    }

    public function exists(): bool
    {
        $sql = $this->grammar->compileExists(clone $this);
        $row = $this->connection->selectOne($sql, $this->getBindings());

        if ($row === null) {
            return false;
        }

        $value = array_values($row)[0] ?? false;

        return (bool) $value;
    }

    public function doesntExist(): bool
    {
        return !$this->exists();
    }

    /**
     * @return \Generator<int, array<string, mixed>>
     */
    public function cursor(): \Generator
    {
        $this->columns ??= ['*'];

        yield from $this->connection->cursor($this->toSql(), $this->getBindings());
    }

    /**
     * Iterate results in chunks using offset pagination.
     *
     * @param callable(list<array<string, mixed>>, int): (bool|void) $callback
     */
    public function chunk(int $count, callable $callback): bool
    {
        if ($count <= 0) {
            throw new InvalidArgumentException('Chunk size must be greater than zero.');
        }

        $page = 1;

        do {
            $results = (clone $this)->forPage($page, $count)->get();

            if ($results === []) {
                break;
            }

            if ($callback($results, $page) === false) {
                return false;
            }

            $page++;
        } while (count($results) === $count);

        return true;
    }

    public function paginate(int $perPage = 15, ?int $page = null): Paginator
    {
        $page ??= Paginator::requestedPage();
        $perPage = max(1, $perPage);

        $total = (clone $this)->withoutOrders()->count();

        $items = (clone $this)->forPage($page, $perPage)->get();

        return new Paginator($items, $total, $perPage, $page);
    }

    protected function withoutOrders(): static
    {
        $this->orders = [];

        return $this;
    }

    // ---------------------------------------------------------------------
    // Writes
    // ---------------------------------------------------------------------

    /**
     * @param array<string, mixed>|list<array<string, mixed>> $values
     */
    public function insert(array $values): bool
    {
        if ($values === []) {
            return true;
        }

        // Returns true when at least one row is affected; callers needing row counts should use insertGetId() or affectingStatement().

        if (array_is_list($values) && is_array($values[0])) {
            $this->inBatches($this->rows($values), fn (array $rows): int => $this->connection->affectingStatement($this->grammar->compileInsertBatch($this, $rows), $this->flatten($rows)));

            return true;
        }

        /** @var array<string, mixed> $values */
        $sql = $this->grammar->compileInsert($this, $values);

        $this->connection->affectingStatement($sql, array_values($values));

        return true;
    }

    /**
     * @param array<string, mixed> $values
     */
    public function insertGetId(array $values, ?string $sequence = null): int
    {
        $sql = $this->grammar->compileInsert($this, $values);

        return $this->connection->insertGetId($sql, array_values($values), $sequence);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function update(array $values): int
    {
        $this->assertOnlyConditions('update');
        $bindings = [];

        foreach ($values as $value) {
            if (!$value instanceof Expression) {
                $bindings[] = $value;
            }
        }

        $sql = $this->grammar->compileUpdate($this, $values);

        return $this->connection->affectingStatement($sql, [...$bindings, ...$this->bindings['where']]);
    }

    public function delete(): int
    {
        $this->assertOnlyConditions('delete');
        $sql = $this->grammar->compileDelete($this);

        return $this->connection->affectingStatement($sql, $this->bindings['where']);
    }

    /**
     * update and delete understand where only. Running them anyway would touch
     * more rows than were asked for.
     */
    protected function assertOnlyConditions(string $verb): void
    {
        if ($this->limit !== null || $this->offset !== null || $this->joins !== [] || $this->unions !== []) {
            throw new InvalidArgumentException("{$verb}() cannot use limit, offset, or join. Select the keys first, then {$verb} with whereIn().");
        }
    }

    /**
     * @param array<string, mixed> $extra
     */
    public function increment(string $column, int|float $amount = 1, array $extra = []): int
    {
        $this->assertColumn($column);

        $columns = [];
        foreach ($extra as $key => $value) {
            $columns[$key] = $value;
        }

        $columns[$column] = new Expression($this->grammar->wrap($column) . ' + ' . $this->number($amount));

        return $this->update($columns);
    }

    /**
     * @param array<string, mixed> $extra
     */
    public function decrement(string $column, int|float $amount = 1, array $extra = []): int
    {
        $this->assertColumn($column);

        $columns = [];
        foreach ($extra as $key => $value) {
            $columns[$key] = $value;
        }

        $columns[$column] = new Expression($this->grammar->wrap($column) . ' - ' . $this->number($amount));

        return $this->update($columns);
    }

    public function truncate(): void
    {
        $this->connection->statement('delete from ' . $this->grammar->wrap((string) $this->from));
    }

    // ---------------------------------------------------------------------
    // Compilation helpers
    // ---------------------------------------------------------------------

    public function toSql(): string
    {
        return $this->grammar->compileSelect($this);
    }

    /**
     * @return list<mixed>
     */
    public function getBindings(): array
    {
        $bindings = [];

        foreach (['select', 'from', 'join', 'where', 'groupBy', 'having', 'union', 'order'] as $type) {
            foreach ($this->bindings[$type] as $binding) {
                $bindings[] = $binding;
            }
        }

        return $bindings;
    }

    public function getGrammar(): Grammar
    {
        return $this->grammar;
    }

    public function newQuery(?string $table = null): self
    {
        return new self($this->connection, $this->grammar, $table ?? $this->from);
    }

    protected function addBinding(string $type, mixed $value): void
    {
        $this->bindings[$type][] = $value;
    }

    /**
     * @param array<int|string, mixed> $values
     */
    protected function addBindings(string $type, array $values): void
    {
        foreach ($values as $value) {
            $this->bindings[$type][] = $value;
        }
    }

    /**
     * @param string|Expression $column
     * @return string|Expression
     */
    protected function resolveColumn(string|Expression $column): string|Expression
    {
        if ($column instanceof Expression || $column === '*') {
            return $column;
        }

        if (str_contains(strtolower($column), ' as ')) {
            $parts = preg_split('/\s+as\s+/i', $column, 2) ?: [$column];
            $this->assertColumn($parts[0]);
            $this->grammar->assertIdentifier($parts[1] ?? '');

            return $column;
        }

        $this->assertColumn($column);

        return $column;
    }

    public function assertColumn(mixed $column): void
    {
        if ($column instanceof Expression) {
            return;
        }

        $column = (string) $column;

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.(\*|[A-Za-z_][A-Za-z0-9_]*))?$/', $column) !== 1) {
            throw new InvalidArgumentException(
                "Invalid column identifier [{$column}]. Raw SQL is not accepted here; use an Expression or a raw method explicitly.",
            );
        }

        if ($this->allowedColumns !== null) {
            $base = str_contains($column, '.') ? substr($column, (int) strrpos($column, '.') + 1) : $column;

            if ($base !== '*' && !in_array($base, $this->allowedColumns, true)) {
                throw new InvalidArgumentException("Column [{$column}] is not in the allowed column list.");
            }
        }
    }

    protected function assertOperator(string $operator): void
    {
        if (!in_array(strtolower(trim($operator)), self::OPERATORS, true)) {
            throw new InvalidArgumentException("Unsupported operator [{$operator}].");
        }
    }

    protected function baseName(string $column): string
    {
        return str_contains($column, '.') ? substr($column, (int) strrpos($column, '.') + 1) : $column;
    }

    protected function number(int|float $value): string
    {
        return is_int($value) ? (string) $value : (string) round($value, 8);
    }
}
