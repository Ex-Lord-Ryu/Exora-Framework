<?php

declare(strict_types=1);

use Exora\Core\Application;
use Exora\Database\DatabaseManager;

if (!function_exists('db')) {
    /**
     * Resolve the database manager or a specific connection.
     */
    function db(?string $connection = null): DatabaseManager|Exora\Database\Connection
    {
        $manager = null;
        $app = Application::getInstance();

        if ($app !== null && $app->has(DatabaseManager::class)) {
            $resolved = $app->make(DatabaseManager::class);

            if ($resolved instanceof DatabaseManager) {
                $manager = $resolved;
            }
        }

        $manager ??= \Exora\Database\DB::getManager();

        if ($manager === null) {
            throw new RuntimeException('Database manager is not configured. Register DatabaseServiceProvider.');
        }

        return $connection === null ? $manager : $manager->connection($connection);
    }
}
