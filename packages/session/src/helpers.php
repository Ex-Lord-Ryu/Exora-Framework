<?php

declare(strict_types=1);

use Exora\Core\Application;
use Exora\Core\Support\Arr;
use Exora\Session\Csrf;
use Exora\Session\Session;

if (!function_exists('session')) {
    /**
     * Read/write a session value, or return the Session instance when called without arguments.
     */
    function session(?string $key = null, mixed $default = null): mixed
    {
        $app = Application::getInstance();

        if ($app === null || !$app->has(Session::class)) {
            throw new RuntimeException('Session is not available. Register SessionServiceProvider.');
        }

        $session = $app->make(Session::class);

        if (!$session instanceof Session) {
            throw new RuntimeException('Session is not available.');
        }

        if ($key === null) {
            return $session;
        }

        return $session->get($key, $default);
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        $app = Application::getInstance();

        if ($app === null || !$app->has(Csrf::class)) {
            throw new RuntimeException('CSRF service is not available. Register SessionServiceProvider.');
        }

        $csrf = $app->make(Csrf::class);

        if (!$csrf instanceof Csrf) {
            throw new RuntimeException('CSRF service is not available.');
        }

        return $csrf->token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        $app = Application::getInstance();

        if ($app === null || !$app->has(Csrf::class)) {
            throw new RuntimeException('CSRF service is not available. Register SessionServiceProvider.');
        }

        $csrf = $app->make(Csrf::class);

        if (!$csrf instanceof Csrf) {
            throw new RuntimeException('CSRF service is not available.');
        }

        return $csrf->field();
    }
}

if (!function_exists('old')) {
    /**
     * Get old input flashed from the previous request.
     */
    function old(string $key, mixed $default = null): mixed
    {
        $session = session();
        $old = $session instanceof Session ? $session->getOldInput() : [];

        return Arr::get($old, $key, $default);
    }
}
