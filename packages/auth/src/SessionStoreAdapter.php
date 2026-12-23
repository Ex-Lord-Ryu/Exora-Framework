<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Session\Session;

/**
 * SessionGuardStore backed by Exora\Session\Session.
 */
class SessionStoreAdapter implements SessionGuardStore
{
    public const REMEMBER_COOKIE = 'exora_remember';

    public function __construct(protected Session $session, protected int $rememberSeconds = 2592000)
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
        $this->session->queueCookie(self::REMEMBER_COOKIE, (string) $id, $this->rememberSeconds);
    }

    public function forgetRemember(): void
    {
        $this->session->queueCookie(self::REMEMBER_COOKIE, '', 0);
    }

    public function getRememberedId(): mixed
    {
        return $this->session->cookie(self::REMEMBER_COOKIE);
    }
}
