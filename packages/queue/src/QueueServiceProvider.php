<?php

declare(strict_types=1);

namespace Exora\Queue;

use Exora\Core\Application;
use Exora\Core\ServiceProvider;
use Exora\Database\DatabaseManager;

class QueueServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(QueueManager::class, function (Application $app): QueueManager {
            $config = $app->config('queue', []);

            return new QueueManager($app, is_array($config) ? $config : []);
        });

        $this->app->alias(QueueManager::class, 'queue');
    }

    public function boot(): void
    {
        // Ensure the jobs/failed_jobs tables exist when using the database driver.
        $manager = $this->app->make(QueueManager::class);

        if (!$manager instanceof QueueManager || !$manager->driver() instanceof DatabaseDriver) {
            return;
        }

        if (!$this->app->has(DatabaseManager::class)) {
            return;
        }

        $db = $this->app->make(DatabaseManager::class);

        if (!$db instanceof DatabaseManager) {
            return;
        }

        $schema = $db->connection()->getSchemaBuilder();

        if (!$schema->hasTable('jobs')) {
            $schema->create('jobs', function (\Exora\Database\Schema\Blueprint $table): void {
                $table->increments('id');
                $table->string('queue')->index();
                $table->text('payload');
                $table->integer('attempts')->default(0);
                $table->integer('max_tries')->default(3);
                $table->integer('timeout')->default(60);
                $table->integer('backoff')->default(0);
                $table->integer('max_exceptions')->default(1);
                $table->integer('available_at');
                $table->integer('reserved_at')->nullable();
                $table->integer('created_at');
            });
        }

        if (!$schema->hasTable('failed_jobs')) {
            $schema->create('failed_jobs', function (\Exora\Database\Schema\Blueprint $table): void {
                $table->increments('id');
                $table->string('queue');
                $table->text('payload');
                $table->text('exception');
                $table->integer('failed_at');
            });
        }
    }
}
