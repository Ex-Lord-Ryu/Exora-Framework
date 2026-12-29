<?php

declare(strict_types=1);

namespace Exora\Auth;

/**
 * Session-based authentication guard for web routes.
 */
class SessionGuard
{
    private static ?string $decoy = null;

    protected const SESSION_KEY = '_auth_id';

    /** Fingerprint of the password this session was opened with. */
    protected const PASSWORD_KEY = '_auth_password';

    protected ?Authenticatable $user = null;

    protected bool $userResolved = false;

    protected bool $loggedOut = false;

    public function __construct(
        protected UserProvider $provider,
        protected SessionGuardStore $session,
        protected ?RememberTokens $tokens = null,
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
        $this->user = $id !== null ? $this->resume($id) : $this->recall();
        $this->userResolved = true;

        return $this->user;
    }

    /**
     * The session's user, unless the password changed since it logged in: that
     * ends every other session of the account.
     */
    protected function resume(mixed $id): ?Authenticatable
    {
        $user = $this->provider->retrieveById($id);
        $fingerprint = $this->session->get(self::PASSWORD_KEY);

        if ($user !== null && is_string($fingerprint) && !hash_equals($fingerprint, $this->fingerprint($user))) {
            $this->session->forget(self::SESSION_KEY);
            $this->session->forget(self::PASSWORD_KEY);

            return null;
        }

        return $user;
    }

    protected function fingerprint(Authenticatable $user): string
    {
        return hash('sha256', $user->getAuthPassword());
    }

    /**
     * Log in again from the "remember me" cookie once the session is gone.
     */
    protected function recall(): ?Authenticatable
    {
        $token = $this->tokens !== null ? $this->session->getRememberedId() : null;

        if (!is_string($token)) {
            return null;
        }

        $user = $this->tokens?->user($token, $this->provider);

        if ($user === null) {
            $this->session->forgetRemember();

            return null;
        }

        $this->session->regenerate();
        $this->session->put(self::SESSION_KEY, $user->getAuthIdentifier());
        $this->session->put(self::PASSWORD_KEY, $this->fingerprint($user));

        return $user;
    }

    protected function revokeRememberToken(): void
    {
        $token = $this->session->getRememberedId();

        if (is_string($token)) {
            $this->tokens?->forget($token);
            $this->session->forgetRemember();
        }
    }

    /**
     * Attempt to authenticate with the given credentials.
     *
     * @param array<string, mixed> $credentials
     */
    public function attempt(array $credentials, bool $remember = false): bool
    {
        $user = $this->validate($credentials);

        if ($user === null) {
            return false;
        }

        $this->login($user, $remember);

        return true;
    }

    /**
     * The user these credentials belong to, without logging in: for a second
     * step such as two-factor authentication.
     *
     * @param array<string, mixed> $credentials
     */
    public function validate(array $credentials): ?Authenticatable
    {
        $user = $this->provider->retrieveByCredentials($credentials);

        if ($user === null) {
            // Same work as for a wrong password, so the time does not tell
            // which addresses have an account.
            if (is_string($credentials['password'] ?? null)) {
                // @phpstan-ignore staticMethod.resultUnused (only the time matters)
                Hash::check($credentials['password'], self::$decoy ??= Hash::make(bin2hex(random_bytes(16))));
            }

            return null;
        }

        if (!$this->provider->validateCredentials($user, $credentials)) {
            return null;
        }

        // Rehash first: a remember token is tied to the stored hash.
        if (isset($credentials['password']) && is_string($credentials['password'])) {
            $this->provider->rehashPasswordIfRequired($user, $credentials['password']);
            $user = $this->provider->retrieveById($user->getAuthIdentifier()) ?? $user;
        }

        return $user;
    }

    public function login(Authenticatable $user, bool $remember = false): void
    {
        $this->user = $user;
        $this->userResolved = true;
        $this->loggedOut = false;

        // Regenerate the session id on login to prevent session fixation.
        $this->session->regenerate();

        $this->session->put(self::SESSION_KEY, $user->getAuthIdentifier());
        $this->session->put(self::PASSWORD_KEY, $this->fingerprint($user));

        // A cookie left by whoever used this browser before must not outlive this login.
        $this->revokeRememberToken();

        if ($remember && $this->tokens !== null) {
            $this->session->rememberUser($this->tokens->issue($user));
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
        $this->session->forget(self::PASSWORD_KEY);
        $this->revokeRememberToken();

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
