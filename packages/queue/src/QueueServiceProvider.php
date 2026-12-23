<?php

declare(strict_types=1);

namespace Exora\Queue;

use Exora\Core\Application;
use Exora\Core\ServiceProvider;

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
}
