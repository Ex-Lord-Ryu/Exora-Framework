<?php

declare(strict_types=1);

namespace Exora\Cache;

use Exora\Core\Application;
use Exora\Core\ServiceProvider;

class CacheServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CacheManager::class, function (Application $app): CacheManager {
            $driver = (string) $app->config('cache.default', 'file');

            if ($driver === 'array') {
                return new CacheManager(new ArrayStore());
            }

            $path = (string) $app->config('cache.stores.file.path', $app->basePath('storage' . DIRECTORY_SEPARATOR . 'cache'));

            return new CacheManager(new FileStore($path));
        });

        $this->app->alias(CacheManager::class, 'cache');
    }
}
