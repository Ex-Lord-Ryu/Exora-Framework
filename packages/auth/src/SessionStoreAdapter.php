<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Session\Session;

/**
 * SessionGuardStore backed by Exora\Session\Session.
 */
class SessionStoreAdapter implements SessionGuardStore
{
    public const REMEMBER_KEY = '_auth_remember';

    public function __construct(protected Session $session)
    {
    }

    public function get(string $key): mixed
    {
        return $this->session->get($key);
    }

    public function put(string $key, mixed $value): void
    {
        $this->session->put($key, $value);
    }

    public function forget(string $key): void
    {
        $this->session->forget($key);
    }

    public function regenerate(): void
    {
        $this->session->regenerate();
    }

    public function invalidate(): void
    {
        $this->session->invalidate();
    }

    public function rememberUser(mixed $id): void
    {
        $this->session->put(self::REMEMBER_KEY, $id);
    }

    public function forgetRemember(): void
    {
        $this->session->forget(self::REMEMBER_KEY);
    }

    public function getRememberedId(): mixed
    {
        return $this->session->get(self::REMEMBER_KEY);
    }
}
