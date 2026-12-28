<?php

declare(strict_types=1);

namespace Exora\Database;

use Exora\Database\Query\Builder;
use Exora\Database\Query\Expression;

/**
 * Static facade for database access.
 */
class DB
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

    public static function connection(?string $name = null): Connection
    {
        return static::manager()->connection($name);
    }

    public static function table(string $table, ?string $connection = null): Builder
    {
        return static::connection($connection)->table($table);
    }

    /**
     * @template T
     * @param callable(Connection): T $callback
     * @return T
     */
    public static function transaction(callable $callback, ?string $connection = null, int $attempts = 1): mixed
    {
        return static::connection($connection)->transaction($callback, $attempts);
    }

    /**
     * @param array<int, mixed> $bindings
     * @return list<array<string, mixed>>
     */
    public static function select(string $sql, array $bindings = [], ?string $connection = null): array
    {
        return static::connection($connection)->select($sql, $bindings);
    }

    /**
     * @param array<int, mixed> $bindings
     * @return array<string, mixed>|null
     */
    public static function selectOne(string $sql, array $bindings = [], ?string $connection = null): ?array
    {
        return static::connection($connection)->selectOne($sql, $bindings);
    }

    /**
     * @param array<int, mixed> $bindings
     */
    public static function statement(string $sql, array $bindings = [], ?string $connection = null): int
    {
        return static::connection($connection)->affectingStatement($sql, $bindings);
    }

    public static function raw(string $value): Expression
    {
        return new Expression($value);
    }

    public static function schema(?string $connection = null): Schema\Builder
    {
        return static::connection($connection)->getSchemaBuilder();
    }

    /**
     * @param array<int, mixed> $arguments
     */
    public static function __callStatic(string $name, array $arguments): mixed
    {
        return static::connection()->{$name}(...$arguments);
    }

    protected static function manager(): DatabaseManager
    {
        if (static::$manager === null) {
            throw new DatabaseException('DB facade has no database manager. Register DatabaseServiceProvider first.');
        }

        return static::$manager;
    }
}
