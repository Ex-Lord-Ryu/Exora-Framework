<?php

declare(strict_types=1);

namespace Exora\Session;

/**
 * CSRF token generation and constant-time verification, stored in the session.
 */
class Csrf
{
    protected const SESSION_KEY = '_csrf_token';

    public function __construct(protected Session $session)
    {
    }

    /**
     * Get the current token, generating one if needed.
     */
    public function token(): string
    {
        $token = $this->session->get(self::SESSION_KEY);

        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $this->session->put(self::SESSION_KEY, $token);
        }

        return $token;
    }

    /**
     * Regenerate the token (call after login/logout).
     */
    public function regenerate(): string
    {
        $token = bin2hex(random_bytes(32));
        $this->session->put(self::SESSION_KEY, $token);

        return $token;
    }

    public function verify(?string $token): bool
    {
        $expected = $this->session->get(self::SESSION_KEY);

        if (!is_string($expected) || $expected === '' || $token === null || $token === '') {
            return false;
        }

        return hash_equals($expected, $token);
    }

    /**
     * Hidden input field for HTML forms.
     */
    public function field(): string
    {
        return '<input type="hidden" name="_token" value="' . e($this->token()) . '">';
    }
}
