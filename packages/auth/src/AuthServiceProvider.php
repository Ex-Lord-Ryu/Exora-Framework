<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Auth\OAuth\SocialLogin;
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

            // "auth.model": your own user class, a subclass of User.
            $model = $app->config('auth.model', User::class);

            if (!is_string($model) || !is_a($model, User::class, true)) {
                throw new \RuntimeException('The auth.model setting must name a class that extends ' . User::class . '.');
            }

            return new DatabaseUserProvider($manager->connection(), $table, $model);
        });

        $this->app->singleton(SessionGuardStore::class, function (Application $app): SessionGuardStore {
            $session = $app->make(Session::class);

            if (!$session instanceof Session) {
                throw new \RuntimeException('Session is not available. Register SessionServiceProvider.');
            }

            $days = (int) $app->config('auth.remember_days', 30);

            return new \Exora\Auth\SessionStoreAdapter($session, $days * 86400);
        });

        $this->app->singleton(RememberTokens::class, function (Application $app): RememberTokens {
            $manager = $app->make(DatabaseManager::class);

            if (!$manager instanceof DatabaseManager) {
                throw new \RuntimeException('DatabaseManager is not available. Register DatabaseServiceProvider.');
            }

            return new RememberTokens(
                $manager->connection(),
                (string) $app->config('auth.remember_table', 'remember_tokens'),
                (int) $app->config('auth.remember_days', 30),
            );
        });

        $this->app->singleton(ApiTokens::class, function (Application $app): ApiTokens {
            $manager = $app->make(DatabaseManager::class);

            if (!$manager instanceof DatabaseManager) {
                throw new \RuntimeException('DatabaseManager is not available. Register DatabaseServiceProvider.');
            }

            return new ApiTokens($manager->connection());
        });

        $this->app->singleton(PasswordResetTokens::class, function (Application $app): PasswordResetTokens {
            $manager = $app->make(DatabaseManager::class);

            if (!$manager instanceof DatabaseManager) {
                throw new \RuntimeException('DatabaseManager is not available. Register DatabaseServiceProvider.');
            }

            return new PasswordResetTokens(
                $manager->connection(),
                (string) $app->config('auth.reset_table', 'password_reset_tokens'),
                (int) $app->config('auth.reset_minutes', 60),
            );
        });

        $this->app->singleton(EmailVerification::class, function (Application $app): EmailVerification {
            $manager = $app->make(DatabaseManager::class);

            if (!$manager instanceof DatabaseManager) {
                throw new \RuntimeException('DatabaseManager is not available. Register DatabaseServiceProvider.');
            }

            $tokens = new PasswordResetTokens(
                $manager->connection(),
                (string) $app->config('auth.verification_table', 'email_verification_tokens'),
                (int) $app->config('auth.verification_minutes', 60),
            );

            return new EmailVerification(
                $manager->connection(),
                $tokens,
                filter_var($app->config('auth.verify_email', false), FILTER_VALIDATE_BOOLEAN),
                (string) $app->config('auth.table', 'users'),
            );
        });

        $this->app->singleton(TwoFactor::class, function (Application $app): TwoFactor {
            $manager = $app->make(DatabaseManager::class);

            if (!$manager instanceof DatabaseManager) {
                throw new \RuntimeException('DatabaseManager is not available. Register DatabaseServiceProvider.');
            }

            return new TwoFactor(
                $manager->connection(),
                (string) $app->config('app.key', ''),
                filter_var($app->config('auth.two_factor', false), FILTER_VALIDATE_BOOLEAN),
                (string) $app->config('auth.two_factor_table', 'two_factor_secrets'),
            );
        });

        $this->app->singleton(SocialLogin::class, function (Application $app): SocialLogin {
            $session = $app->make(Session::class);

            if (!$session instanceof Session) {
                throw new \RuntimeException('Session is not available. Register SessionServiceProvider.');
            }

            return new SocialLogin($session, (array) $app->config('auth.social', []), (string) $app->config('app.url', ''));
        });

        $this->app->singleton(AuthManager::class, function (Application $app): AuthManager {
            return new AuthManager($app);
        });

        $this->app->singleton(Permissions::class, function (Application $app): Permissions {
            $manager = $app->make(DatabaseManager::class);

            if (!$manager instanceof DatabaseManager) {
                throw new \RuntimeException('DatabaseManager is not available. Register DatabaseServiceProvider.');
            }

            return new Permissions($manager->connection());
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

            // Permissions stored per role; a project without a database has none.
            $gate->fallback(static function (?Authenticatable $user, string $ability) use ($app): bool {
                if ($user === null || !$app->has(DatabaseManager::class)) {
                    return false;
                }

                $permissions = $app->make(Permissions::class);

                return $permissions instanceof Permissions && $permissions->allows($user, $ability);
            });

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
