<?php

declare(strict_types=1);

namespace Exora\Auth;

/**
 * Session-based authentication guard for web routes.
 */
class SessionGuard
{
    protected const SESSION_KEY = '_auth_id';

    protected ?Authenticatable $user = null;

    protected bool $userResolved = false;

    protected bool $loggedOut = false;

    public function __construct(
        protected UserProvider $provider,
        protected SessionGuardStore $session,
    ) {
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
        if ($this->loggedOut) {
            return null;
        }

        if ($this->userResolved) {
            return $this->user;
        }

        $id = $this->session->get(self::SESSION_KEY);
        $this->user = $id !== null ? $this->provider->retrieveById($id) : null;
        $this->userResolved = true;

        return $this->user;
    }

    /**
     * Attempt to authenticate with the given credentials.
     *
     * @param array<string, mixed> $credentials
     */
    public function attempt(array $credentials, bool $remember = false): bool
    {
        $user = $this->provider->retrieveByCredentials($credentials);

        if ($user === null) {
            return false;
        }

        if (!$this->provider->validateCredentials($user, $credentials)) {
            return false;
        }

        $this->login($user, $remember);

        if (isset($credentials['password']) && is_string($credentials['password'])) {
            $this->provider->rehashPasswordIfRequired($user, $credentials['password']);
        }

        return true;
    }

    public function login(Authenticatable $user, bool $remember = false): void
    {
        $this->user = $user;
        $this->userResolved = true;
        $this->loggedOut = false;

        // Regenerate the session id on login to prevent session fixation.
        $this->session->regenerate();

        $this->session->put(self::SESSION_KEY, $user->getAuthIdentifier());

        if ($remember) {
            $this->session->rememberUser($user->getAuthIdentifier());
        }
    }

    public function loginUsingId(mixed $id, bool $remember = false): ?Authenticatable
    {
        $user = $this->provider->retrieveById($id);

        if ($user === null) {
            return null;
        }

        $this->login($user, $remember);

        return $user;
    }

    public function logout(): void
    {
        $this->session->forget(self::SESSION_KEY);
        $this->session->forgetRemember();

        $this->user = null;
        $this->userResolved = true;
        $this->loggedOut = true;

        $this->session->invalidate();
    }

    public function getProvider(): UserProvider
    {
        return $this->provider;
    }

    public function setUser(Authenticatable $user): void
    {
        $this->user = $user;
        $this->userResolved = true;
    }
}
