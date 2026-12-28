<?php

declare(strict_types=1);

namespace Exora\Database\Orm\Relations;

use Exora\Core\Support\Str;
use Exora\Database\Orm\Model;
use Exora\Database\Query\Builder;

class HasOne extends Relation
{
    protected string $foreignKey;

    protected string $localKey;

    /**
     * @param class-string<Model> $related
     */
    public function __construct(Model $parent, string $related, ?string $foreignKey = null, ?string $localKey = null)
    {
        parent::__construct($parent, $related);

        $this->localKey = $localKey ?? $parent->getKeyName();
        $this->foreignKey = $foreignKey ?? Str::snake($this->basename($parent::class)) . '_' . $this->localKey;
    }

    public function getForeignKeyName(): string
    {
        return $this->foreignKey;
    }

    public function getLocalKeyName(): string
    {
        return $this->localKey;
    }

    public function getResults(): ?Model
    {
        $value = $this->parent->getAttribute($this->localKey);

        if ($value === null) {
            return null;
        }

        return $this->relatedQuery()->where($this->foreignKey, '=', $value)->first();
    }

    public function constrainExistence(Builder $query, string $parent, string $related): void
    {
        $query->whereColumn($related . '.' . $this->foreignKey, '=', $parent . '.' . $this->localKey);
    }

    public function eagerLoad(array $models, string $relationName): void
    {
        $dictionary = $this->groupByKeys($models, $this->localKey, $this->foreignKey);

        foreach ($models as $model) {
            $key = $model->getAttribute($this->localKey);
            $group = $key !== null ? ($dictionary[(string) $key] ?? []) : [];

            $model->setRelation($relationName, $group[0] ?? null);
            $model->markEagerLoaded($relationName);
        }
    }
}
