<?php

declare(strict_types=1);

namespace Exora\Database\Orm;

use Exora\Database\Connection;
use Exora\Database\Query\Builder;
use Exora\Database\Query\Paginator;

/**
 * Query builder specialised for a Model: hydrates rows into models, eager loads
 * relations, honors soft deletes, and streams with cursor()/chunk().
 *
 * Fluent query methods (where, orderBy, limit, ...) are forwarded to the inner
 * query builder and keep returning this instance for chaining.
 *
 * @method ModelQuery where(mixed $column, mixed $operator = null, mixed $value = null, string $boolean = 'and')
 * @method ModelQuery orWhere(mixed $column, mixed $operator = null, mixed $value = null)
 * @method ModelQuery whereIn(string $column, array<int|string, mixed> $values, string $boolean = 'and', bool $not = false)
 * @method ModelQuery whereNotIn(string $column, array<int|string, mixed> $values, string $boolean = 'and')
 * @method ModelQuery whereNull(string $column, string $boolean = 'and', bool $not = false)
 * @method ModelQuery whereNotNull(string $column, string $boolean = 'and')
 * @method ModelQuery whereBetween(string $column, mixed $min, mixed $max, string $boolean = 'and')
 * @method ModelQuery orderBy(string $column, string $direction = 'asc')
 * @method ModelQuery orderByDesc(string $column)
 * @method ModelQuery latest(string $column = 'created_at')
 * @method ModelQuery oldest(string $column = 'created_at')
 * @method ModelQuery limit(int $limit)
 * @method ModelQuery offset(int $offset)
 * @method ModelQuery take(int $limit)
 * @method ModelQuery skip(int $offset)
 * @method ModelQuery forPage(int $page, int $perPage = 15)
 * @method ModelQuery select(array|string|mixed ...$columns)
 * @method ModelQuery selectRaw(string $expression, array<int|string, mixed> $bindings = [])
 * @method ModelQuery join(string $table, string $first, string $operator, string $second, ?string $alias = null)
 * @method ModelQuery leftJoin(string $table, string $first, string $operator, string $second, ?string $alias = null)
 * @method ModelQuery groupBy(string|mixed ...$columns)
 * @method ModelQuery having(string $column, string $operator, mixed $value, string $boolean = 'and')
 * @method ModelQuery distinct()
 * @method ModelQuery allowColumns(list<string> $columns)
 * @method ModelQuery reorder(?string $column = null, string $direction = 'asc')
 * @method int count(string $column = '*')
 * @method int update(array<string, mixed> $values)
 * @method bool insert(array<string, mixed> $values)
 * @method int insertGetId(array<string, mixed> $values, ?string $sequence = null)
 * @method mixed value(string $column)
 * @method array<int|string, mixed> pluck(string $column, ?string $key = null)
 * @method bool exists()
 * @method bool doesntExist()
 */
class ModelQuery
{
    use QueriesRelationships;

    protected Builder $query;

    /** @var list<string> */
    protected array $eagerLoad = [];

    public function __construct(protected Model $model, ?Connection $connection = null)
    {
        $this->query = new Builder($connection ?? $model->getConnection(), null, $model->getTable());

        if ($model->usesSoftDeletes()) {
            $this->query->scope = ['type' => 'Null', 'column' => $model->getTable() . '.' . $model->getDeletedAtColumn(), 'boolean' => 'and'];
        }
    }

    public function __clone()
    {
        $this->query = clone $this->query;
    }

    /**
     * @param (\Closure(static, mixed): mixed) $then
     * @param (\Closure(static, mixed): mixed)|null $otherwise
     */
    public function when(mixed $condition, \Closure $then, ?\Closure $otherwise = null): static
    {
        if ($condition) {
            $then($this, $condition);
        } elseif ($otherwise !== null) {
            $otherwise($this, $condition);
        }

        return $this;
    }

    /**
     * @param array<int, mixed> $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        if (!method_exists($this->query, $name)) {
            // scopeCheap() on the model is cheap() on its query.
            $scope = 'scope' . ucfirst($name);

            if (method_exists($this->model, $scope)) {
                return $this->model->{$scope}($this, ...$arguments) ?? $this;
            }

            throw new \BadMethodCallException('Call to undefined method ' . $this->model::class . "::{$name}().");
        }

        $result = $this->query->{$name}(...$arguments);

        return $result === $this->query ? $this : $result;
    }

    public function getQuery(): Builder
    {
        return $this->query;
    }

    public function getModel(): Model
    {
        return $this->model;
    }

    // ---------------------------------------------------------------------
    // Soft deletes
    // ---------------------------------------------------------------------

    public function withTrashed(): static
    {
        $this->query->scope = null;

        return $this;
    }

    public function onlyTrashed(): static
    {
        $this->query->scope = [
            'type' => 'NotNull',
            'column' => $this->model->getTable() . '.' . $this->model->getDeletedAtColumn(),
            'boolean' => 'and',
        ];

        return $this;
    }

    // ---------------------------------------------------------------------
    // Eager loading
    // ---------------------------------------------------------------------

    /**
     * @param string|list<string> ...$relations
     */
    public function with(string|array ...$relations): static
    {
        foreach ($relations as $relation) {
            foreach (is_array($relation) ? $relation : [$relation] as $name) {
                $this->eagerLoad[] = $name;
            }
        }

        return $this;
    }

    /**
     * @param list<string> $relations
     */
    public function setEagerLoads(array $relations): static
    {
        $this->eagerLoad = array_values($relations);

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getEagerLoads(): array
    {
        return $this->eagerLoad;
    }

    /**
     * @param list<Model> $models
     * @param list<string> $relations
     */
    public function loadRelations(array $models, array $relations): void
    {
        $this->eagerLoadRelationsOn($models, $relations);
    }

    /**
     * @param list<Model> $models
     * @param list<string> $relations
     */
    protected function eagerLoadRelationsOn(array $models, array $relations): void
    {
        if ($models === []) {
            return;
        }

        foreach ($relations as $name) {
            $this->eagerLoadRelation($models, $name);
        }
    }

    /**
     * @param list<Model> $models
     */
    protected function eagerLoadRelation(array $models, string $name): void
    {
        if ($models === []) {
            return;
        }

        $parts = explode('.', $name, 2);
        $relationName = $parts[0];
        $nested = $parts[1] ?? null;

        $first = $models[0];

        if (!RelationMethod::exists($first, $relationName)) {
            throw new RelationNotFoundException("Call to undefined relationship [{$relationName}] on model [" . $first::class . '].');
        }

        $relation = $first->{$relationName}();

        if (!$relation instanceof Relations\Relation) {
            throw new RelationNotFoundException("Method [{$relationName}] on model [" . $first::class . '] is not a relationship.');
        }

        $relation->eagerLoad($models, $relationName);

        if ($nested !== null) {
            $next = [];

            foreach ($models as $model) {
                $value = $model->getRelation($relationName);

                if ($value instanceof ModelCollection) {
                    foreach ($value->models() as $related) {
                        $next[] = $related;
                    }
                } elseif ($value instanceof Model) {
                    $next[] = $value;
                }
            }

            $this->eagerLoadRelation($next, $nested);
        }
    }

    // ---------------------------------------------------------------------
    // Reads
    // ---------------------------------------------------------------------

    /**
     * Raw rows without hydration.
     *
     * @return list<array<string, mixed>>
     */
    public function getRows(): array
    {
        return $this->query->get();
    }

    public function get(): ModelCollection
    {
        $rows = $this->query->get();
        $models = [];

        foreach ($rows as $row) {
            $models[] = $this->model->newFromRow($row);
        }

        $collection = new ModelCollection($models);

        if ($this->eagerLoad !== []) {
            $this->eagerLoadRelationsOn($models, $this->eagerLoad);
        }

        return $collection;
    }

    public function first(): ?Model
    {
        $model = (clone $this)->limit(1)->get()->models()[0] ?? null;

        if ($model instanceof Model) {
            // A single model is not part of a collection; detach the shared relation context.
            $model->setRelationContext(null);
        }

        return $model;
    }

    /**
     * The first match, or a new unsaved model with these attributes.
     *
     * @param array<string, mixed> $attributes to look for
     * @param array<string, mixed> $values     added to a new one
     */
    public function firstOrNew(array $attributes, array $values = []): Model
    {
        $query = clone $this;
        $query->getQuery()->groupWheres();

        foreach ($attributes as $column => $value) {
            $query->where($column, '=', $value);
        }

        return $query->first() ?? (new ($this->model::class)())->fill($attributes + $values);
    }

    /**
     * @param array<string, mixed> $attributes
     * @param array<string, mixed> $values
     */
    public function firstOrCreate(array $attributes, array $values = []): Model
    {
        $model = $this->firstOrNew($attributes, $values);

        if ($model->exists()) {
            return $model;
        }

        try {
            $model->save();
        } catch (\Exora\Database\UniqueConstraintViolationException $e) {
            // Another request made it in the meantime.
            $model = $this->firstOrNew($attributes);

            if (!$model->exists()) {
                throw $e;
            }
        }

        return $model;
    }

    /**
     * @param array<string, mixed> $attributes
     * @param array<string, mixed> $values
     */
    public function updateOrCreate(array $attributes, array $values = []): Model
    {
        $model = $this->firstOrCreate($attributes, $values);

        if (!$model->wasRecentlyCreated()) {
            $model->fill($values)->save();
        }

        return $model;
    }

    public function find(int|string $id, string $column = ''): ?Model
    {
        $column = $column === '' ? $this->model->getKeyName() : $column;
        $query = clone $this;
        $query->getQuery()->groupWheres();

        return $query->where($column, '=', $id)->first();
    }

    public function findOrFail(int|string $id, string $column = ''): Model
    {
        $model = $this->find($id, $column);

        if ($model === null) {
            throw new ModelNotFoundException('Model [' . $this->model::class . "] with id [{$id}] was not found.");
        }

        return $model;
    }

    public function firstOrFail(): Model
    {
        $model = $this->first();

        if ($model === null) {
            throw new ModelNotFoundException('Model [' . $this->model::class . '] was not found.');
        }

        return $model;
    }

    /**
     * Stream models one by one without buffering the whole result set.
     *
     * @return \Generator<int, Model>
     */
    public function cursor(): \Generator
    {
        foreach ($this->query->cursor() as $row) {
            yield $this->model->newFromRow($row);
        }
    }

    /**
     * Process models in chunks ordered by primary key. Eager loads are applied per chunk.
     *
     * @param callable(ModelCollection, int): (bool|void) $callback
     */
    public function chunk(int $count, callable $callback): bool
    {
        if ($count <= 0) {
            throw new \InvalidArgumentException('Chunk size must be greater than zero.');
        }

        $keyName = $this->model->getTable() . '.' . $this->model->getKeyName();
        $lastId = null;
        $page = 0;

        do {
            $query = clone $this;
            $query->reorder($keyName, 'asc')->limit($count);

            if ($lastId !== null && $lastId !== '') {
                $query->getQuery()->groupWheres();
                $query->where($keyName, '>', $lastId);
            }

            $models = $query->get();

            if ($models->count() === 0) {
                break;
            }

            $page++;

            if ($callback($models, $page) === false) {
                return false;
            }

            $list = $models->models();
            $last = end($list);
            $lastId = $last instanceof Model ? $last->getKey() : null;
        } while ($models->count() === $count && $lastId !== null);

        return true;
    }

    public function paginate(int $perPage = 15, ?int $page = null): Paginator
    {
        $page ??= Paginator::requestedPage();
        $perPage = max(1, $perPage);

        $total = (clone $this)->reorder()->count();
        $items = (clone $this)->forPage($page, $perPage)->get();

        return new Paginator($items->models(), $total, $perPage, $page);
    }

    // ---------------------------------------------------------------------
    // Writes
    // ---------------------------------------------------------------------

    /**
     * Delete matching rows. Honors soft deletes.
     */
    public function delete(): int
    {
        if ($this->model->usesSoftDeletes()) {
            return $this->update([$this->model->getDeletedAtColumn() => date('Y-m-d H:i:s')]);
        }

        return $this->query->delete();
    }

    public function forceDelete(): int
    {
        return $this->query->delete();
    }
}
