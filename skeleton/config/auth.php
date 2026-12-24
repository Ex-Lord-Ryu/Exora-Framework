<?php

return [
    'default' => 'session',
    'table' => 'users',
    'login' => '/login',
    // Where to go after logging in, and where guest pages send signed-in users.
    'home' => '/dashboard',
    'remember_days' => 30,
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
    'policies' => [],
];
