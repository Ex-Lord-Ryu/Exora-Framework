<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Http\Request;

/**
 * Token-based authentication guard for API routes.
 *
 * Reads "Authorization: Bearer <token>" and looks up the user by the hashed
 * token stored in the users table (api_token column).
 */
class TokenGuard
{
    protected ?Authenticatable $user = null;

    protected bool $userResolved = false;

    public function __construct(
        protected UserProvider $provider,
        protected ?Request $request = null,
    ) {
    }

    public function setRequest(Request $request): void
    {
        $this->request = $request;
        $this->user = null;
        $this->userResolved = false;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function guest(): bool
    {
        return !$this->check();
    }

    public function id(): mixed
    {
        return $this->user()?->getAuthIdentifier();
    }

    public function user(): ?Authenticatable
    {
        if ($this->userResolved) {
            return $this->user;
        }

        $this->userResolved = true;

        if ($this->request === null) {
            return null;
        }

        $token = $this->request->bearerToken();

        if ($token === null || $token === '') {
            return null;
        }

        $this->user = $this->provider->retrieveByToken($token);

        return $this->user;
    }

    public function getProvider(): UserProvider
    {
        return $this->provider;
    }
}
