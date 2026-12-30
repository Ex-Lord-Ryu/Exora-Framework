<?php

declare(strict_types=1);

namespace Exora\Database\Orm;

use Closure;
use Exora\Core\Support\Str;
use Exora\Database\Orm\Relations\Relation;
use Exora\Database\Query\Builder;
use Exora\Database\Query\Expression;

/**
 * Filtering and counting by relations.
 */
trait QueriesRelationships
{
    /**
     * Models that have at least one related one that fits. "posts.comments"
     * goes through both.
     *
     * @param (Closure(ModelQuery): mixed)|null $callback
     */
    public function whereHas(string $relation, ?Closure $callback = null, string $boolean = 'and', bool $not = false): static
    {
        if (str_contains($relation, '.')) {
            [$relation, $rest] = explode('.', $relation, 2);
            $inner = $callback;
            $callback = static fn (ModelQuery $query) => $query->whereHas($rest, $inner);
        }

        $this->query->whereExists($this->relationQuery($relation, $callback)->select(new Expression('1')), $boolean, $not);

        return $this;
    }

    /**
     * @param (Closure(ModelQuery): mixed)|null $callback
     */
    public function orWhereHas(string $relation, ?Closure $callback = null): static
    {
        return $this->whereHas($relation, $callback, 'or');
    }

    /**
     * @param (Closure(ModelQuery): mixed)|null $callback
     */
    public function whereDoesntHave(string $relation, ?Closure $callback = null): static
    {
        return $this->whereHas($relation, $callback, 'and', true);
    }

    public function has(string $relation): static
    {
        return $this->whereHas($relation);
    }

    public function doesntHave(string $relation): static
    {
        return $this->whereDoesntHave($relation);
    }

    /**
     * Add "posts_count" for every model, without loading the posts.
     *
     * @param string|array<int|string, string|Closure> ...$relations names, or name => closure
     */
    public function withCount(string|array ...$relations): static
    {
        foreach ($relations as $group) {
            foreach ((array) $group as $key => $value) {
                $name = $value instanceof Closure ? (string) $key : $value;
                $sub = $this->relationQuery($name, $value instanceof Closure ? $value : null)->select(new Expression('count(*)'));

                if ($this->query->columns === null) {
                    $this->query->select($this->model->getTable() . '.*');
                }

                $this->query->selectRaw(
                    '(' . $sub->toSql() . ') as ' . $this->query->getGrammar()->wrap(Str::snake($name) . '_count'),
                    $sub->getBindings(),
                );
            }
        }

        return $this;
    }

    /**
     * The related rows of the row being looked at.
     *
     * @param (Closure(ModelQuery): mixed)|null $callback
     */
    private function relationQuery(string $name, ?Closure $callback): Builder
    {
        $relation = RelationMethod::exists($this->model, $name) ? $this->model->{$name}() : null;

        if (!$relation instanceof Relation) {
            throw new RelationNotFoundException('There is no relation [' . $name . '] on [' . $this->model::class . '].');
        }

        $related = $relation->getRelated();
        $table = $related->getTable();
        $query = $related->newQuery();
        // A relation to its own table needs a second name for it.
        $alias = $table === $this->model->getTable() ? $table . '_sub' : $table;

        if ($alias !== $table) {
            $query->getQuery()->from($table, $alias);

            if ($query->getQuery()->scope !== null) {
                $query->getQuery()->scope['column'] = $alias . '.' . $related->getDeletedAtColumn();
            }
        }

        if ($callback !== null) {
            $callback($query);
            // An "or" of the callback must not escape the tie to the outer row.
            $query->getQuery()->groupWheres();
        }

        $relation->constrainExistence($query->getQuery(), $this->model->getTable(), $alias);

        return $query->getQuery();
    }
}
