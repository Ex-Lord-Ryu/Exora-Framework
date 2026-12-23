<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Core\Application;
use Exora\Core\ServiceProvider;
use Exora\Database\DatabaseManager;
use Exora\Session\Session;

class AuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(UserProvider::class, function (Application $app): UserProvider {
            $manager = $app->make(DatabaseManager::class);

            if (!$manager instanceof DatabaseManager) {
                throw new \RuntimeException('DatabaseManager is not available. Register DatabaseServiceProvider.');
            }

            $table = (string) $app->config('auth.table', 'users');

            return new DatabaseUserProvider($manager->connection(), $table);
        });

        $this->app->singleton(SessionGuardStore::class, function (Application $app): SessionGuardStore {
            $session = $app->make(Session::class);

            if (!$session instanceof Session) {
                throw new \RuntimeException('Session is not available. Register SessionServiceProvider.');
            }

            return new \Exora\Auth\SessionStoreAdapter($session);
        });

        $this->app->singleton(AuthManager::class, function (Application $app): AuthManager {
            return new AuthManager($app);
        });

        $this->app->singleton(Gate::class, function (Application $app): Gate {
            $manager = $app->make(AuthManager::class);
            $gate = new Gate(static function () use ($manager): ?Authenticatable {
                return $manager instanceof AuthManager ? $manager->guard()->user() : null;
            });

            $policies = $app->config('auth.policies', []);

            if (is_array($policies)) {
                foreach ($policies as $model => $policy) {
                    if (is_string($model) && is_string($policy) && class_exists($model) && class_exists($policy)) {
                        $gate->policy($model, $policy);
                    }
                }
            }

            return $gate;
        });

        $this->app->singleton(RateLimiter::class, function (Application $app): RateLimiter {
            $path = (string) $app->config('auth.rate_limit_path', $app->basePath('storage' . DIRECTORY_SEPARATOR . 'rate-limits'));

            return new RateLimiter(new FileRateLimitStore($path));
        });

        $this->app->alias(AuthManager::class, 'auth');
        $this->app->alias(Gate::class, 'gate');
    }
}
