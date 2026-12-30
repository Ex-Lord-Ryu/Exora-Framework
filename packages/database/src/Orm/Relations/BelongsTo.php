<?php

declare(strict_types=1);

namespace Exora\Database\Orm\Relations;

use Exora\Core\Support\Str;
use Exora\Database\Orm\Model;
use Exora\Database\Query\Builder;

class BelongsTo extends Relation
{
    protected string $foreignKey;

    protected string $ownerKey;

    /**
     * @param class-string<Model> $related
     */
    public function __construct(Model $parent, string $related, ?string $foreignKey = null, ?string $ownerKey = null)
    {
        parent::__construct($parent, $related);

        $relatedInstance = $this->getRelated();
        $this->ownerKey = $ownerKey ?? $relatedInstance->getKeyName();
        $this->foreignKey = $foreignKey ?? Str::snake($this->basename($related)) . '_' . $this->ownerKey;
    }

    public function getForeignKeyName(): string
    {
        return $this->foreignKey;
    }

    public function getOwnerKeyName(): string
    {
        return $this->ownerKey;
    }

    public function getResults(): ?Model
    {
        $value = $this->parent->getAttribute($this->foreignKey);

        if ($value === null) {
            return null;
        }

        return $this->relatedQuery()->where($this->ownerKey, '=', $value)->first();
    }

    public function constrainExistence(Builder $query, string $parent, string $related): void
    {
        $query->whereColumn($related . '.' . $this->ownerKey, '=', $parent . '.' . $this->foreignKey);
    }

    public function eagerLoad(array $models, string $relationName): void
    {
        $keys = [];

        foreach ($models as $model) {
            $value = $model->getAttribute($this->foreignKey);

            if ($value !== null) {
                $keys[(string) $value] = $value;
            }
        }

        /** @var array<string, Model> $dictionary */
        $dictionary = [];

        foreach ($this->batches($keys) as $batch) {
            foreach ($this->relatedQuery()->whereIn($this->ownerKey, $batch)->get()->models() as $related) {
                $key = $related->getAttribute($this->ownerKey);

                if ($key !== null) {
                    $dictionary[(string) $key] = $related;
                }
            }
        }

        foreach ($models as $model) {
            $key = $model->getAttribute($this->foreignKey);

            $model->setRelation($relationName, $key !== null ? ($dictionary[(string) $key] ?? null) : null);
            $model->markEagerLoaded($relationName);
        }
    }
}
