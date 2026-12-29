<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Core\Application;

/**
 * Resolves guards (session for web, token for API) and the active guard.
 */
class AuthManager
{
    /** @var array<string, SessionGuard|TokenGuard> */
    protected array $guards = [];

    protected ?string $defaultGuard = null;

    public function __construct(protected Application $app)
    {
    }

    /**
     * @return SessionGuard|TokenGuard
     */
    public function guard(?string $name = null): SessionGuard|TokenGuard
    {
        $name ??= $this->getDefaultDriver();

        if (isset($this->guards[$name])) {
            return $this->guards[$name];
        }

        return $this->guards[$name] = $this->resolve($name);
    }

    /**
     * @return SessionGuard|TokenGuard
     */
    protected function resolve(string $name): SessionGuard|TokenGuard
    {
        $provider = $this->app->make(UserProvider::class);

        if (!$provider instanceof UserProvider) {
            throw new \RuntimeException('User provider is not available.');
        }

        if ($name === 'token') {
            $tokens = $this->app->has(ApiTokens::class) && $this->app->has(\Exora\Database\DatabaseManager::class)
                ? $this->app->make(ApiTokens::class)
                : null;
            $guard = new TokenGuard($provider, null, $tokens instanceof ApiTokens ? $tokens : null);
            $guard->setRequest(\Exora\Http\Request::capture());

            return $guard;
        }

        if ($name === 'session') {
            $store = $this->app->make(SessionGuardStore::class);

            if (!$store instanceof SessionGuardStore) {
                throw new \RuntimeException('Session guard store is not available.');
            }

            // Remember me needs the database; without one the guard is session-only.
            $tokens = $this->app->has(RememberTokens::class) && $this->app->has(\Exora\Database\DatabaseManager::class)
                ? $this->app->make(RememberTokens::class)
                : null;

            return new SessionGuard($provider, $store, $tokens instanceof RememberTokens ? $tokens : null);
        }

        throw new \InvalidArgumentException("Auth guard [{$name}] is not defined.");
    }

    public function shouldUse(?string $name): void
    {
        if ($name !== null) {
            $this->defaultGuard = $name;
        }
    }

    public function getDefaultDriver(): string
    {
        if ($this->defaultGuard !== null) {
            return $this->defaultGuard;
        }

        $configured = $this->app->config('auth.default', 'session');

        return is_string($configured) && $configured !== '' ? $configured : 'session';
    }

    public function forgetGuards(): void
    {
        $this->guards = [];
    }
}
