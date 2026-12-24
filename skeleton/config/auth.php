<?php

declare(strict_types=1);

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
    'policies' => [],
];
