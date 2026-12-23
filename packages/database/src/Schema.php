<?php

declare(strict_types=1);

namespace Exora\Database;

use Exora\Database\Schema\Builder as SchemaBuilder;

/**
 * Static facade for the Schema Builder.
 *
 * @method static void create(string $table, \Closure $callback)
 * @method static void createIfNotExists(string $table, \Closure $callback)
 * @method static void table(string $table, \Closure $callback)
 * @method static void drop(string $table)
 * @method static void dropIfExists(string $table)
 * @method static void rename(string $from, string $to)
 * @method static bool hasTable(string $table)
 * @method static bool hasColumn(string $table, string $column)
 * @method static list<string> getColumnListing(string $table)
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
