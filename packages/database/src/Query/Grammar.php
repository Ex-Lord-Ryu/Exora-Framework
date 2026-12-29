<?php

declare(strict_types=1);

namespace Exora\Database\Query;

use InvalidArgumentException;

abstract class Grammar
{
    /**
     * Quote a single identifier segment.
     */
    abstract protected function wrapValue(string $value): string;

    /**
     * SQL suffix for LIMIT/OFFSET.
     */
    abstract public function compileLimit(?int $limit, ?int $offset): string;

    protected function wrapFrom(Builder $query): string
    {
        return $query->rawFrom ? (string) $query->from : $this->wrap($query->from);
    }

    /**
     * Wrap a column/table identifier, supporting "table.column", "*", "column as alias".
     */
    public function wrap(mixed $value): string
    {
        if ($value instanceof Expression) {
            return $value->getValue();
        }

        $value = (string) $value;

        if ($value === '*') {
            return '*';
        }

        if (str_contains(strtolower($value), ' as ')) {
            $parts = preg_split('/\s+as\s+/i', $value, 2) ?: [$value];
            $alias = $parts[1] ?? '';
            $this->assertIdentifier($alias);

            return $this->wrap($parts[0]) . ' as ' . $this->wrapValue($alias);
        }

        if (str_contains($value, '.')) {
            $segments = explode('.', $value);

            return implode('.', array_map(function (string $segment): string {
                return $segment === '*' ? '*' : $this->wrapValue($segment);
            }, $segments));
        }

        return $this->wrapValue($value);
    }

    /**
     * @param list<string|Expression> $columns
     */
    public function columnize(array $columns): string
    {
        return implode(', ', array_map(fn (mixed $column): string => $this->wrap($column), $columns));
    }

    /**
     * @param list<string|Expression> $columns
     */
    public function columnizeArray(array $columns): string
    {
        return implode(', ', array_map(fn (mixed $column): string => $this->wrap($column), $columns));
    }

    public function parameter(mixed $value): string
    {
        return $value instanceof Expression ? $value->getValue() : '?';
    }

    /**
     * @param list<string> $values
     */
    public function parameterize(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }

    public function assertIdentifier(string $identifier): void
    {
        if ($identifier === '*') {
            return;
        }

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $identifier) !== 1) {
            throw new InvalidArgumentException("Invalid column identifier [{$identifier}]. Column names must be plain identifiers.");
        }
    }

    /**
     * @param array<int|string, mixed> $values
     */
    public function compileInsert(Builder $query, array $values): string
    {
        $table = $this->wrapFrom($query);

        if ($values === []) {
            return "insert into {$table} default values";
        }

        $columns = array_map(fn (int|string $key): string => $this->wrap((string) $key), array_keys($values));
        $placeholders = $this->parameterize(array_values($values));

        return "insert into {$table} (" . implode(', ', $columns) . ') values (' . $placeholders . ')';
    }

    /**
     * @param list<array<int|string, mixed>> $rows
     */
    public function compileInsertBatch(Builder $query, array $rows): string
    {
        if ($rows === []) {
            return '';
        }

        $table = $this->wrapFrom($query);
        $columns = array_map(fn (int|string $key): string => $this->wrap((string) $key), array_keys($rows[0]));

        $placeholders = [];
        foreach ($rows as $row) {
            $placeholders[] = '(' . $this->parameterize(array_values($row)) . ')';
        }

        return "insert into {$table} (" . implode(', ', $columns) . ') values ' . implode(', ', $placeholders);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function compileUpdate(Builder $query, array $values): string
    {
        $table = $this->wrapFrom($query);
        $columns = [];

        foreach ($values as $column => $value) {
            $columns[] = $this->wrap((string) $column) . ' = ' . $this->parameter($value);
        }

        $sql = "update {$table} set " . implode(', ', $columns);

        $where = $this->compileWheres($query);
        if ($where !== '') {
            $sql .= ' ' . $where;
        }

        return $sql;
    }

    public function compileDelete(Builder $query): string
    {
        $table = $this->wrapFrom($query);
        $sql = "delete from {$table}";

        $where = $this->compileWheres($query);
        if ($where !== '') {
            $sql .= ' ' . $where;
        }

        return $sql;
    }

    public function compileSelect(Builder $query): string
    {
        if ($query->unions !== []) {
            return $this->compileUnion($query);
        }

        $parts = array_filter([
            $this->compileColumns($query),
            $this->compileFrom($query),
            $this->compileJoins($query),
            $this->compileWheres($query),
            $this->compileGroups($query),
            $this->compileHaving($query),
            $this->compileOrders($query),
            $this->compileLimit($query->limit, $query->offset),
            (string) $query->lock,
        ], static fn (string $part): bool => $part !== '');

        return implode(' ', $parts);
    }

    public function compileAggregate(Builder $query, string $function, string $column): string
    {
        $column = $column === '*' ? '*' : ($query->distinct ? 'distinct ' : '') . $this->wrap($column);

        $parts = array_filter([
            "select {$function}({$column}) as aggregate",
            $this->compileFrom($query),
            $this->compileJoins($query),
            $this->compileWheres($query),
            $this->compileGroups($query),
            $this->compileHaving($query),
            (string) $query->lock,
        ], static fn (string $part): bool => $part !== '');

        return implode(' ', $parts);
    }

    protected function compileUnion(Builder $query): string
    {
        $first = clone $query;
        $first->unions = [];
        $first->orders = [];
        $first->limit = $first->offset = null;
        $sql = $this->compileSelect($first);

        foreach ($query->unions as $union) {
            $sql .= ($union['all'] ? ' union all ' : ' union ') . $this->compileSelect($union['query']);
        }

        $tail = array_filter(
            [$this->compileOrders($query), $this->compileLimit($query->limit, $query->offset)],
            static fn (string $part): bool => $part !== '',
        );

        return $tail === [] ? $sql : $sql . ' ' . implode(' ', $tail);
    }

    /**
     * @param non-empty-list<array<string, mixed>> $rows
     */
    public function compileInsertOrIgnore(Builder $query, array $rows): string
    {
        return $this->compileInsertBatch($query, $rows) . ' on conflict do nothing';
    }

    /**
     * @param non-empty-list<array<string, mixed>> $rows
     * @param array<array-key, string>             $uniqueBy
     * @param list<string>                         $update
     */
    public function compileUpsert(Builder $query, array $rows, array $uniqueBy, array $update): string
    {
        $columns = implode(', ', array_map(fn (string $column): string => $this->wrap($column), array_values($uniqueBy)));
        $changes = implode(', ', array_map(fn (string $column): string => $this->wrap($column) . ' = excluded.' . $this->wrap($column), $update));

        return $this->compileInsertBatch($query, $rows) . " on conflict ({$columns}) do update set {$changes}";
    }

    /**
     * @param array<string, mixed> $where
     */
    protected function whereExists(Builder $query, array $where): string
    {
        return 'exists (' . $this->compileSelect($where['query']) . ')';
    }

    /**
     * @param array<string, mixed> $where
     */
    protected function whereNotExists(Builder $query, array $where): string
    {
        return 'not ' . $this->whereExists($query, $where);
    }

    /**
     * @param array<string, mixed> $where
     */
    protected function whereDatePart(Builder $query, array $where): string
    {
        return $this->datePart($where['part'], $this->wrap($where['column'])) . ' ' . $this->operator($where['operator']) . ' ?';
    }

    /**
     * SQLite here; the other databases have their own.
     */
    protected function datePart(string $part, string $column): string
    {
        return match ($part) {
            'month' => "cast(strftime('%m', {$column}) as integer)",
            'year' => "cast(strftime('%Y', {$column}) as integer)",
            default => "date({$column})",
        };
    }

    public function compileCountOf(Builder $query): string
    {
        return 'select count(*) as aggregate from (' . $this->compileSelect($query) . ') as ' . $this->wrapValue('aggregate_table');
    }

    public function compileExists(Builder $query): string
    {
        $select = $this->compileSelect($query);

        return 'select exists(' . $select . ') as ' . $this->wrapValue('exists');
    }

    protected function compileColumns(Builder $query): string
    {
        $columns = $this->columnize($query->columns ?? ['*']);

        return ($query->distinct ? 'select distinct ' : 'select ') . $columns;
    }

    protected function compileFrom(Builder $query): string
    {
        return 'from ' . $this->wrapFrom($query);
    }

    protected function compileJoins(Builder $query): string
    {
        $sql = [];

        foreach ($query->joins as $join) {
            $table = $join['table'] instanceof Expression ? $join['table']->getValue() : $this->wrap($join['table']);
            $table .= ' as ' . $this->wrap($join['alias'] ?? $join['table']);
            $first = $this->wrap($join['first']);
            $second = $this->wrap($join['second']);
            $type = strtoupper($join['type']);

            $sql[] = "{$type} join {$table} on {$first} {$join['operator']} {$second}";
        }

        return implode(' ', $sql);
    }

    protected function compileWheres(Builder $query): string
    {
        $parts = [];

        foreach ($query->wheres as $where) {
            $sql = $this->{'where' . $where['type']}($query, $where);
            $parts[] = ($parts === [] ? '' : $where['boolean'] . ' ') . $sql;
        }

        $sql = implode(' ', $parts);

        if ($query->scope !== null) {
            $scope = $this->{'where' . $query->scope['type']}($query, $query->scope);
            $sql = match (true) {
                $sql === '' => $scope,
                $this->hasAlternatives($query->wheres) => "{$scope} and ({$sql})",
                default => "{$scope} and {$sql}",
            };
        }

        return $sql === '' ? '' : 'where ' . $sql;
    }

    /**
     * Whether an "or" may be among these conditions (raw SQL might hold one).
     *
     * @param list<array<string, mixed>> $wheres
     */
    public function hasAlternatives(array $wheres): bool
    {
        foreach ($wheres as $index => $where) {
            if (($index > 0 && $where['boolean'] === 'or') || $where['type'] === 'Raw') {
                return true;
            }
        }

        return false;
    }

    public function compileLock(bool $skipLocked): string
    {
        return '';
    }

    /**
     * @param array<string, mixed> $where
     */
    protected function whereBasic(Builder $query, array $where): string
    {
        $column = $this->wrap($where['column']);
        $operator = $this->operator($where['operator']);

        if ($where['value'] instanceof Expression) {
            return "{$column} {$operator} {$where['value']->getValue()}";
        }

        return "{$column} {$operator} " . $this->parameter($where['value']);
    }

    /**
     * @param array<string, mixed> $where
     */
    protected function whereColumn(Builder $query, array $where): string
    {
        return $this->wrap($where['first']) . ' ' . $this->operator($where['operator']) . ' ' . $this->wrap($where['second']);
    }

    /**
     * @param array<string, mixed> $where
     */
    protected function whereIn(Builder $query, array $where): string
    {
        $column = $this->wrap($where['column']);

        if ($where['values'] === []) {
            return '0 = 1';
        }

        return $column . ' in (' . $this->parameterize($where['values']) . ')';
    }

    /**
     * @param array<string, mixed> $where
     */
    protected function whereNotIn(Builder $query, array $where): string
    {
        $column = $this->wrap($where['column']);

        if ($where['values'] === []) {
            return '1 = 1';
        }

        return $column . ' not in (' . $this->parameterize($where['values']) . ')';
    }

    /**
     * @param array<string, mixed> $where
     */
    protected function whereNull(Builder $query, array $where): string
    {
        return $this->wrap($where['column']) . ' is null';
    }

    /**
     * @param array<string, mixed> $where
     */
    protected function whereNotNull(Builder $query, array $where): string
    {
        return $this->wrap($where['column']) . ' is not null';
    }

    /**
     * @param array<string, mixed> $where
     */
    protected function whereBetween(Builder $query, array $where): string
    {
        $column = $this->wrap($where['column']);
        $min = $this->parameter($where['values'][0]);
        $max = $this->parameter($where['values'][1]);

        return "{$column} between {$min} and {$max}";
    }

    /**
     * @param array<string, mixed> $where
     */
    protected function whereRaw(Builder $query, array $where): string
    {
        return '(' . $where['sql'] . ')';
    }

    /**
     * @param array<string, mixed> $where
     */
    protected function whereNested(Builder $query, array $where): string
    {
        /** @var Builder $nested */
        $nested = $where['query'];
        $sql = $this->compileWheres($nested);

        // Remove the leading "where " keyword from the nested query.
        return '(' . preg_replace('/^where /', '', $sql) . ')';
    }

    protected function operator(string $operator): string
    {
        $allowed = ['=', '<', '>', '<=', '>=', '<>', '!=', 'like', 'not like'];

        $lower = strtolower(trim($operator));

        if (!in_array($lower, $allowed, true)) {
            throw new InvalidArgumentException("Unsupported where operator [{$operator}].");
        }

        return $lower === 'not like' ? 'not like' : $lower;
    }

    protected function compileGroups(Builder $query): string
    {
        if ($query->groups === []) {
            return '';
        }

        return 'group by ' . $this->columnize($query->groups);
    }

    protected function compileHaving(Builder $query): string
    {
        if ($query->havings === []) {
            return '';
        }

        $parts = [];
        foreach ($query->havings as $having) {
            $parts[] = ($parts === [] ? '' : $having['boolean'] . ' ')
                . ($having['operator'] === '' ? $this->wrap($having['column']) : $this->wrap($having['column']) . ' ' . $this->operator($having['operator']) . ' ?');
        }

        return 'having ' . implode(' ', $parts);
    }

    protected function compileOrders(Builder $query): string
    {
        if ($query->orders === []) {
            return '';
        }

        $parts = [];
        foreach ($query->orders as $order) {
            // Raw order by has its direction, if any, in the text.
            $direction = match (strtolower($order['direction'])) {
                '' => '',
                'desc' => ' desc',
                default => ' asc',
            };
            $parts[] = $this->wrap($order['column']) . $direction;
        }

        return 'order by ' . implode(', ', $parts);
    }
}
