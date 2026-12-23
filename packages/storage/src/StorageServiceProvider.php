<?php

declare(strict_types=1);

namespace Exora\Storage;

use Exora\Core\Application;
use Exora\Core\ServiceProvider;

class StorageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(StorageManager::class, fn (Application $app): StorageManager => new StorageManager($app));
        $this->app->alias(StorageManager::class, 'storage');
    }
}
