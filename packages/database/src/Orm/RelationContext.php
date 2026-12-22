<?php

declare(strict_types=1);

namespace Exora\Database\Orm;

/**
 * Shared context for a group of models returned by one query. When a relation
 * is accessed lazily on any model of the group, it is loaded for the whole
 * group in a single query — preventing N+1 automatically.
 */
class RelationContext
{
    /** @var list<Model> */
    public array $models = [];

    /** @var array<string, bool> */
    public array $loaded = [];
}
