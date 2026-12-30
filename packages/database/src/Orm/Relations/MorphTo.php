<?php

declare(strict_types=1);

namespace Exora\Database\Orm\Relations;

use Exora\Database\Orm\Model;
use Exora\Database\Query\Builder;

/**
 * The inverse of morphOne and morphMany: the owner can be of several models.
 */
class MorphTo extends Relation
{
    public function __construct(Model $parent, private readonly string $name)
    {
        // There is no one related class; the parent stands in for it.
        parent::__construct($parent, $parent::class);
    }

    public function getResults(): ?Model
    {
        $class = Model::morphedModel((string) $this->parent->getAttribute($this->name . '_type'));
        $id = $this->parent->getAttribute($this->name . '_id');

        if ($class === null || $id === null) {
            return null;
        }

        return $class::query()->where((new $class())->getKeyName(), '=', $id)->first();
    }

    public function eagerLoad(array $models, string $relationName): void
    {
        $wanted = [];

        foreach ($models as $model) {
            $type = (string) $model->getAttribute($this->name . '_type');
            $id = $model->getAttribute($this->name . '_id');

            if ($type !== '' && $id !== null) {
                $wanted[$type][(string) $id] = $id;
            }
        }

        $found = [];

        foreach ($wanted as $type => $ids) {
            $class = Model::morphedModel((string) $type);

            if ($class === null) {
                continue;
            }

            foreach ($this->batches($ids) as $batch) {
                foreach ($class::query()->whereIn((new $class())->getKeyName(), $batch)->get()->models() as $owner) {
                    $found[$type][(string) $owner->getKey()] = $owner;
                }
            }
        }

        foreach ($models as $model) {
            $type = (string) $model->getAttribute($this->name . '_type');
            $id = (string) $model->getAttribute($this->name . '_id');

            $model->setRelation($relationName, $found[$type][$id] ?? null);
            $model->markEagerLoaded($relationName);
        }
    }

    public function constrainExistence(Builder $query, string $parent, string $related): void
    {
        throw new \LogicException('whereHas() and withCount() cannot be used on morphTo(); filter on the *_type column.');
    }
}
