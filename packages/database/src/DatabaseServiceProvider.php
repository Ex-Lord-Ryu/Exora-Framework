<?php

declare(strict_types=1);

namespace Exora\Database;

use Exora\Core\Config\Repository as ConfigRepository;
use Exora\Core\Container\Container;
use Exora\Core\ServiceProvider;
use Exora\Database\Orm\Model;

class DatabaseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DatabaseManager::class, function (Container $app): DatabaseManager {
            $config = $app->make('config');
            $database = $config instanceof ConfigRepository ? $config->get('database', []) : [];

            return new DatabaseManager(is_array($database) ? $database : []);
        });

        $this->app->alias(DatabaseManager::class, 'db');
    }

    public function boot(): void
    {
        $manager = $this->app->make(DatabaseManager::class);

        if (!$manager instanceof DatabaseManager) {
            return;
        }

        DB::setManager($manager);
        Schema::setManager($manager);
        Model::setConnectionResolver($manager);
        Model::flushEventListeners();

        $config = $this->app->make('config');

        if ($config instanceof ConfigRepository && (bool) $config->get('database.strict_mode', false)) {
            Model::preventLazyLoading(true);
        }
    }
}
