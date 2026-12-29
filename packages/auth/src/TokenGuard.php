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

    /** @var list<string> what the token in use may do */
    protected array $abilities = [];

    public function __construct(
        protected UserProvider $provider,
        protected ?Request $request = null,
        protected ?ApiTokens $tokens = null,
    ) {
    }

    public function setRequest(Request $request): void
    {
        $this->request = $request;
        $this->user = null;
        $this->userResolved = false;
        $this->abilities = [];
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

        if ($this->tokens?->available() === true && ($found = $this->tokens->find($token)) !== null) {
            $this->abilities = $found['abilities'];

            return $this->user = $this->provider->retrieveById($found['user_id']);
        }

        // The single token in users.api_token may do everything.
        $this->user = $this->provider->retrieveByToken($token);
        $this->abilities = $this->user === null ? [] : ['*'];

        return $this->user;
    }

    public function tokenCan(string $ability): bool
    {
        return $this->user() !== null && (in_array('*', $this->abilities, true) || in_array($ability, $this->abilities, true));
    }

    public function getProvider(): UserProvider
    {
        return $this->provider;
    }
}
