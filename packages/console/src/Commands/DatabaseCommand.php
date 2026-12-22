<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Core\Application;
use Exora\Database\DatabaseManager;

abstract class DatabaseCommand extends Command
{
    protected function app(): Application
    {
        $app = Application::getInstance();

        if ($app === null) {
            throw new \RuntimeException('Application has not been bootstrapped.');
        }

        return $app;
    }

    protected function manager(): DatabaseManager
    {
        $manager = $this->app()->make(DatabaseManager::class);

        if (!$manager instanceof DatabaseManager) {
            throw new \RuntimeException('DatabaseManager is not available. Register DatabaseServiceProvider.');
        }

        return $manager;
    }
}
