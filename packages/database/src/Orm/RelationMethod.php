<?php

declare(strict_types=1);

namespace Exora\Database\Orm;

use Exora\Database\Orm\Relations\Relation;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;

/**
 * Decides whether a model method may be called just because its name was asked
 * for: by reading a property, or through with() and whereHas().
 *
 * @internal
 */
final class RelationMethod
{
    public static function exists(Model $model, string $name): bool
    {
        // Methods of the framework are never relations, not even when overridden.
        if (!method_exists($model, $name) || method_exists(Model::class, $name) || method_exists(SoftDeletes::class, $name)) {
            return false;
        }

        $method = new ReflectionMethod($model, $name);

        if (!$method->isPublic() || $method->isStatic() || $method->getNumberOfRequiredParameters() > 0) {
            return false;
        }

        $type = $method->getReturnType();

        // Relations declared without a return type keep working.
        return $type === null || self::mayReturnRelation($type);
    }

    private static function mayReturnRelation(ReflectionType $type): bool
    {
        if ($type instanceof ReflectionUnionType) {
            return array_filter($type->getTypes(), self::mayReturnRelation(...)) !== [];
        }

        return $type instanceof ReflectionNamedType
            && (in_array($type->getName(), ['mixed', 'object'], true) || is_a($type->getName(), Relation::class, true));
    }
}
