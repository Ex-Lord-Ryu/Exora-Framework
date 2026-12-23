<?php

declare(strict_types=1);

use Exora\Cache\CacheManager;
use Exora\Core\Application;

if (!function_exists('cache')) {
    /**
     * Get the cache manager or read/write a cache value.
     *
     *   cache('key', fn() => compute(), 60)   // remember
     *   cache('key')                          // read
     *   cache()->put('key', 'value', 60)      // write
     */
    function cache(?string $key = null, mixed $default = null, int|DateInterval|DateTimeInterface|null $ttl = null): mixed
    {
        $app = Application::getInstance();

        if ($app === null || !$app->has(CacheManager::class)) {
            throw new RuntimeException('Cache is not available. Register CacheServiceProvider.');
        }

        $cache = $app->make(CacheManager::class);

        if (!$cache instanceof CacheManager) {
            throw new RuntimeException('Cache is not available.');
        }

        if ($key === null) {
            return $cache;
        }

        if ($default instanceof Closure) {
            return $cache->remember($key, $ttl, $default);
        }

        return $cache->get($key, $default);
    }
}
