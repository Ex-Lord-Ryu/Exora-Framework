<?php

declare(strict_types=1);

namespace Exora\Database;

use Exora\Database\Schema\Builder as SchemaBuilder;

/**
 * Static facade for the Schema Builder.
 */
class Schema
{
    protected static ?DatabaseManager $manager = null;

    public static function setManager(?DatabaseManager $manager): void
    {
        static::$manager = $manager;
    }

    public static function getManager(): ?DatabaseManager
    {
        return static::$manager;
    }

    /**
     * @param array<int, mixed> $arguments
     */
    public static function __callStatic(string $name, array $arguments): mixed
    {
        if (static::$manager === null) {
            throw new DatabaseException('Schema facade has no database manager. Register DatabaseServiceProvider first.');
        }

        return static::$manager->connection()->getSchemaBuilder()->{$name}(...$arguments);
    }

    public static function connection(?string $name = null): SchemaBuilder
    {
        if (static::$manager === null) {
            throw new DatabaseException('Schema facade has no database manager. Register DatabaseServiceProvider first.');
        }

        return new SchemaBuilder(static::$manager->connection($name));
    }
}
