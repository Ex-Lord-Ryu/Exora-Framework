<?php

declare(strict_types=1);

namespace Exora\Database\Orm\Relations;

use Exora\Core\Support\Str;
use Exora\Database\Orm\Model;
use Exora\Database\Orm\ModelCollection;
use Exora\Database\Orm\ModelQuery;
use Exora\Database\Query\Builder;

class HasManyThrough extends Relation
{
    private readonly Model $through;

    private readonly string $firstKey;

    private readonly string $secondKey;

    /**
     * @param class-string<Model> $related
     * @param class-string<Model> $through
     */
    public function __construct(Model $parent, string $related, string $through, ?string $firstKey = null, ?string $secondKey = null)
    {
        parent::__construct($parent, $related);

        $this->through = new $through();
        $this->firstKey = $firstKey ?? Str::snake($this->basename($parent::class)) . '_' . $parent->getKeyName();
        $this->secondKey = $secondKey ?? Str::snake($this->basename($through)) . '_' . $this->through->getKeyName();
    }

    public function getResults(): mixed
    {
        $value = $this->parent->getAttribute($this->parent->getKeyName());

        if ($value === null) {
            return new ModelCollection([]);
        }

        return new ModelCollection(array_column($this->fetch([$value]), 1));
    }

    public function constrainExistence(Builder $query, string $parent, string $related): void
    {
        $through = $this->through->getTable();

        $query->join($through, $through . '.' . $this->through->getKeyName(), '=', $related . '.' . $this->secondKey)
            ->whereColumn($through . '.' . $this->firstKey, '=', $parent . '.' . $this->parent->getKeyName());

        if ($this->through->usesSoftDeletes()) {
            $query->whereNull($through . '.' . $this->through->getDeletedAtColumn());
        }
    }

    public function eagerLoad(array $models, string $relationName): void
    {
        $keys = [];

        foreach ($models as $model) {
            $value = $model->getAttribute($model->getKeyName());

            if ($value !== null) {
                $keys[(string) $value] = $value;
            }
        }

        $dictionary = [];

        foreach ($keys === [] ? [] : $this->fetch(array_values($keys)) as [$owner, $related]) {
            $dictionary[$owner][] = $related;
        }

        foreach ($models as $model) {
            $this->assign($model, $relationName, $dictionary[(string) $model->getAttribute($model->getKeyName())] ?? []);
            $model->markEagerLoaded($relationName);
        }
    }

    /**
     * @param list<Model> $related
     */
    protected function assign(Model $model, string $relationName, array $related): void
    {
        $model->setRelation($relationName, new ModelCollection($related));
    }

    /**
     * @param list<mixed> $keys
     *
     * @return list<array{string, Model}> the owner's key with each record
     */
    private function fetch(array $keys): array
    {
        $table = $this->getRelated()->getTable();
        $through = $this->through->getTable();
        $found = [];

        foreach ($this->batches($keys) as $batch) {
            foreach ($this->joined()->whereIn($through . '.' . $this->firstKey, $batch)->getRows() as $row) {
                $owner = (string) $row['__through'];
                unset($row['__through']);
                $found[] = [$owner, $this->getRelated()->newFromRow($row)];
            }
        }

        return $found;
    }

    private function joined(): ModelQuery
    {
        $table = $this->getRelated()->getTable();
        $through = $this->through->getTable();
        $query = $this->relatedQuery()
            ->select($table . '.*', $through . '.' . $this->firstKey . ' as __through')
            ->join($through, $through . '.' . $this->through->getKeyName(), '=', $table . '.' . $this->secondKey);

        if ($this->through->usesSoftDeletes()) {
            $query->whereNull($through . '.' . $this->through->getDeletedAtColumn());
        }

        return $query;
    }
}
