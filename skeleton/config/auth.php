<?php

return [
    'default' => 'session',
    'table' => 'users',
    'login' => '/login',
    // Where to go after logging in, and where guest pages send signed-in users.
    'home' => '/dashboard',
    // false closes /register; add accounts with "php exora make:user".
    'registration' => env('AUTH_REGISTRATION', true),
    // Wrong passwords allowed for one account in 15 minutes, from any address. 0 = off.
    'account_attempts' => 20,
    'remember_days' => 30,
    // How long the "confirm" middleware trusts a password entered again.
    'confirm_minutes' => 15,
    'reset_minutes' => 60,
    // Minimum "forgot password" response time; raise it if your SMTP is slower.
    'reset_response_seconds' => (float) env('RESET_RESPONSE_SECONDS', 2),
    // New accounts must open a link sent to their address before the dashboard.
    'verify_email' => env('AUTH_VERIFY_EMAIL', false),
    'verification_minutes' => 60,
    // Lets people add a code from an authenticator app to their login.
    'two_factor' => env('AUTH_TWO_FACTOR', false),
    // Where attempt limits are counted. Tests use a folder of their own.
    'rate_limit_path' => env('RATE_LIMIT_PATH') ?: dirname(__DIR__) . '/storage/rate-limits',
    // "Sign in with ..." buttons appear once both values of a service are set.
    'social' => [
        'google' => ['client_id' => env('GOOGLE_CLIENT_ID'), 'client_secret' => env('GOOGLE_CLIENT_SECRET')],
        'github' => ['client_id' => env('GITHUB_CLIENT_ID'), 'client_secret' => env('GITHUB_CLIENT_SECRET')],
    ],
    'policies' => [],
];
