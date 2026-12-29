<?php

declare(strict_types=1);

namespace Exora\Database\Orm\Relations;

use Exora\Database\Orm\Model;
use Exora\Database\Orm\ModelQuery;
use Exora\Database\Query\Builder;

class MorphMany extends HasMany
{
    private readonly string $typeColumn;

    /**
     * @param class-string<Model> $related
     */
    public function __construct(Model $parent, string $related, string $name)
    {
        parent::__construct($parent, $related, $name . '_id', $parent->getKeyName());
        $this->typeColumn = $name . '_type';
    }

    public function getTypeColumn(): string
    {
        return $this->typeColumn;
    }

    protected function relatedQuery(): ModelQuery
    {
        return parent::relatedQuery()->where($this->typeColumn, '=', $this->parent->getMorphClass());
    }

    public function constrainExistence(Builder $query, string $parent, string $related): void
    {
        parent::constrainExistence($query, $parent, $related);
        $query->where($related . '.' . $this->typeColumn, '=', $this->parent->getMorphClass());
    }
}
