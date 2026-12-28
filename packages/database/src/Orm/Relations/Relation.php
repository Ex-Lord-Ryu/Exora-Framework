<?php

declare(strict_types=1);

namespace Exora\Database\Orm\Relations;

use Exora\Core\Support\Str;
use Exora\Database\Orm\Model;
use Exora\Database\Orm\ModelQuery;
use Exora\Database\Query\Builder;

abstract class Relation
{
    /** @var class-string<Model> */
    protected string $related;

    /**
     * @param class-string<Model> $related
     */
    public function __construct(protected Model $parent, string $related)
    {
        if (!is_subclass_of($related, Model::class)) {
            throw new \InvalidArgumentException("Related class [{$related}] must extend " . Model::class . '.');
        }

        $this->related = $related;
    }

    public function getParent(): Model
    {
        return $this->parent;
    }

    public function getRelated(): Model
    {
        $class = $this->related;

        return new $class();
    }

    protected function relatedQuery(): ModelQuery
    {
        return $this->getRelated()->newQuery();
    }

    /**
     * Tie a subquery on the related table to the outer row, for whereHas() and
     * withCount(). $related is the name the related table has in the subquery.
     */
    abstract public function constrainExistence(Builder $query, string $parent, string $related): void;

    /**
     * Result for a single (parent) model.
     */
    abstract public function getResults(): mixed;

    /**
     * Load the relation for a set of parent models using one query (or two for
     * belongsToMany) and assign the results on each model.
     *
     * @param list<Model> $models
     */
    abstract public function eagerLoad(array $models, string $relationName): void;

    protected function basename(string $class): string
    {
        $pos = strrpos($class, '\\');

        return $pos === false ? $class : substr($class, $pos + 1);
    }

    protected function relatedKeyName(): string
    {
        return (string) Str::snake($this->basename($this->related));
    }

    /**
     * Group eager-loaded models by a key attribute.
     *
     * @param list<Model> $models
     * @return array<string, list<Model>>
     */
    protected function groupByKeys(array $models, string $keyAttribute, string $foreignKeyColumn): array
    {
        $keys = [];

        foreach ($models as $model) {
            $value = $model->getAttribute($keyAttribute);

            if ($value !== null) {
                $keys[(string) $value] = $value;
            }
        }

        $dictionary = [];

        if ($keys !== []) {
            foreach ($this->relatedQuery()->whereIn($foreignKeyColumn, array_values($keys))->get()->models() as $related) {
                $foreign = $related->getAttribute($foreignKeyColumn);

                if ($foreign !== null) {
                    $dictionary[(string) $foreign][] = $related;
                }
            }
        }

        return $dictionary;
    }
}
