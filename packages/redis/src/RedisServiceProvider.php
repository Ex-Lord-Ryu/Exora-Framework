<?php

declare(strict_types=1);

namespace Exora\Redis;

use Exora\Core\Application;
use Exora\Core\ServiceProvider;

class RedisServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Client::class, function (Application $app): Client {
            $config = (array) $app->config('redis', []);

            return new Client(
                (string) ($config['host'] ?? '127.0.0.1'),
                (int) ($config['port'] ?? 6379),
                (string) ($config['password'] ?? ''),
                (string) ($config['username'] ?? ''),
                (int) ($config['database'] ?? 0),
                (string) ($config['prefix'] ?? 'exora:'),
                (float) ($config['timeout'] ?? 5.0),
            );
        });

        $this->app->alias(Client::class, 'redis');
    }
}
