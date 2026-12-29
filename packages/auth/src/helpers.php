<?php

declare(strict_types=1);

use Exora\Auth\Authenticatable;
use Exora\Auth\AuthManager;
use Exora\Auth\Gate;
use Exora\Auth\Hash;
use Exora\Auth\SessionGuard;
use Exora\Auth\TokenGuard;
use Exora\Core\Application;

if (!function_exists('auth')) {
    /**
     * Get the auth manager, a guard, or the authenticated user.
     */
    function auth(?string $guard = null): AuthManager|SessionGuard|TokenGuard|Authenticatable
    {
        $app = Application::getInstance();

        if ($app === null || !$app->has(AuthManager::class)) {
            throw new RuntimeException('Auth is not available. Register AuthServiceProvider.');
        }

        $manager = $app->make(AuthManager::class);

        if (!$manager instanceof AuthManager) {
            throw new RuntimeException('Auth is not available.');
        }

        if ($guard === null) {
            return $manager;
        }

        return $manager->guard($guard);
    }
}

if (!function_exists('gate')) {
    /**
     * Get the Gate instance.
     */
    function gate(): Gate
    {
        $app = Application::getInstance();

        if ($app === null || !$app->has(Gate::class)) {
            throw new RuntimeException('Gate is not available. Register AuthServiceProvider.');
        }

        $gate = $app->make(Gate::class);

        if (!$gate instanceof Gate) {
            throw new RuntimeException('Gate is not available.');
        }

        return $gate;
    }
}

if (!function_exists('can')) {
    /**
     * Check whether the current user can perform an ability.
     */
    function can(string $ability, mixed ...$arguments): bool
    {
        return gate()->allows($ability, ...$arguments);
    }
}

if (!function_exists('cannot')) {
    /**
     * Check whether the current user cannot perform an ability.
     */
    function cannot(string $ability, mixed ...$arguments): bool
    {
        return gate()->denies($ability, ...$arguments);
    }
}

if (!function_exists('hash_password')) {
    /**
     * Hash a password using Argon2id when available.
     */
    function hash_password(string $password): string
    {
        return Hash::make($password);
    }
}

if (!function_exists('check_password')) {
    /**
     * Verify a password against a hash.
     */
    function check_password(string $password, string $hash): bool
    {
        return Hash::check($password, $hash);
    }
}

if (!function_exists('bcrypt')) {
    function bcrypt(#[SensitiveParameter] string $password): string
    {
        return Hash::make($password);
    }
}
