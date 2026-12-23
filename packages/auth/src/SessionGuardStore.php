<?php

declare(strict_types=1);

namespace Exora\Auth;

/**
 * Thin abstraction over the session used by the auth guards, so guards can be
 * tested without a real HTTP session and remember-me cookies can be handled.
 */
interface SessionGuardStore
{
    public function get(string $key): mixed;

    public function put(string $key, mixed $value): void;

    public function forget(string $key): void;

    public function regenerate(): void;

    public function invalidate(): void;

    /**
     * @param mixed $id the remember token to keep on the client
     */
    public function rememberUser(mixed $id): void;

    public function forgetRemember(): void;

    public function getRememberedId(): mixed;
}
