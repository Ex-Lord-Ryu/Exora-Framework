<?php

declare(strict_types=1);

namespace Exora\Database\Orm\Relations;

use Exora\Database\Orm\Model;

class HasOneThrough extends HasManyThrough
{
    public function getResults(): ?Model
    {
        return parent::getResults()->models()[0] ?? null;
    }

    protected function assign(Model $model, string $relationName, array $related): void
    {
        $model->setRelation($relationName, $related[0] ?? null);
    }
}
