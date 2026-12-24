<?php

declare(strict_types=1);

namespace Exora\Database;

/**
 * Create the database a MySQL or PostgreSQL connection names. It only ever
 * creates: a database that already exists is left as it is, and the server
 * refuses the request.
 */
class DatabaseCreator
{
    /**
     * Whether an error says the database is what is missing.
     */
    public static function isMissing(string $message): bool
    {
        return stripos($message, '[1049]') !== false
            || stripos($message, 'Unknown database') !== false
            || preg_match('/database ".*" does not exist/i', $message) === 1;
    }

    /**
     * Names that need no special care on either server.
     */
    public static function isSafeName(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{1,63}$/', $name) === 1;
    }

    /**
     * @param array<string, mixed> $config a mysql or pgsql connection
     */
    public static function create(array $config): void
    {
        $driver = (string) ($config['driver'] ?? '');
        $name = (string) ($config['database'] ?? '');

        if ($driver !== 'mysql' && $driver !== 'pgsql') {
            throw new DatabaseException("A database cannot be created for [{$driver}].");
        }

        if (!self::isSafeName($name)) {
            throw new DatabaseException("Use only letters, numbers, \"_\", and \"-\" in a database name, not [{$name}].");
        }

        // Connect to the server itself; PostgreSQL always needs some database.
        $config['database'] = $driver === 'pgsql' ? 'postgres' : '';
        $sql = $driver === 'pgsql'
            ? 'CREATE DATABASE "' . $name . '"'
            : 'CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';

        (new Connection($config, 'create'))->pdo()->exec($sql);
    }
}
