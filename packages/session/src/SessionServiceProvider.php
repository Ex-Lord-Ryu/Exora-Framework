<?php

declare(strict_types=1);

namespace Exora\Session;

use Exora\Core\Application;
use Exora\Core\ServiceProvider;
use Exora\Redis\Client;

class SessionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SessionConfig::class, function (Application $app): SessionConfig {
            $config = $app->config('session', []);

            $session = SessionConfig::fromArray(is_array($config) ? $config : []);

            if ($session->secure === null && $app->isProduction()) {
                $session->secure = true;
            }

            return $session;
        });

        $this->app->singleton(SessionStore::class, function (Application $app): SessionStore {
            $config = $app->make(SessionConfig::class);

            if (!$config instanceof SessionConfig) {
                throw new \RuntimeException('Session config is not available.');
            }

            if ($config->driver === 'array') {
                return new ArraySessionStore();
            }

            if ($config->driver === 'redis') {
                $redis = $app->make(Client::class);

                if (!$redis instanceof Client) {
                    throw new \RuntimeException('Redis is not available. Register RedisServiceProvider.');
                }

                return new RedisSessionStore($redis, $config->lifetime);
            }

            $path = $config->files !== '' ? $config->files : $app->basePath('storage' . DIRECTORY_SEPARATOR . 'framework' . DIRECTORY_SEPARATOR . 'sessions');

            return new FileSessionStore($path, $config->lifetime);
        });

        $this->app->singleton(Session::class, function (Application $app): Session {
            $store = $app->make(SessionStore::class);
            $config = $app->make(SessionConfig::class);

            if (!$store instanceof SessionStore || !$config instanceof SessionConfig) {
                throw new \RuntimeException('Session services are not available.');
            }

            return new Session($store, $config);
        });

        $this->app->singleton(Csrf::class, fn (Application $app): Csrf => new Csrf($app->make(Session::class)));
    }
}
