<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use Exora\Auth\AuthManager;
use Exora\Auth\DatabaseUserProvider;
use Exora\Auth\RateLimiter;
use Exora\Auth\SessionGuard;
use Exora\Http\Exception\ValidationException;
use Exora\Http\Request;

/**
 * Yang dipakai bersama oleh halaman-halaman akun.
 */
abstract class AuthController
{
    public function __construct(
        protected AuthManager $auth,
        protected RateLimiter $limiter,
    ) {
    }

    protected function guard(): SessionGuard
    {
        $guard = $this->auth->guard('session');

        if (!$guard instanceof SessionGuard) {
            throw new \RuntimeException('Halaman akun memakai guard "session".');
        }

        return $guard;
    }

    protected function users(): DatabaseUserProvider
    {
        $provider = $this->guard()->getProvider();

        if (!$provider instanceof DatabaseUserProvider) {
            throw new \RuntimeException('Halaman akun memakai DatabaseUserProvider.');
        }

        return $provider;
    }

    /**
     * Emails are stored and looked up in lower case.
     */
    protected function inputEmail(Request $request): string
    {
        $email = $request->input('email');

        return is_string($email) ? strtolower(trim($email)) : '';
    }

    /**
     * Reject after more than $max attempts within $seconds seconds.
     */
    protected function throttle(string $key, int $max, int $seconds, string $field = 'email'): void
    {
        if ($this->limiter->hit($key, $seconds) > $max) {
            $this->fail($field, __('Too many attempts. Try again in :seconds seconds.', [
                'seconds' => $this->limiter->availableIn($key),
            ]));
        }
    }

    protected function fail(string $field, string $message): never
    {
        throw new ValidationException($message, [$field => [$message]]);
    }
}
