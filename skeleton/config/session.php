<?php

return [
    'driver' => env('SESSION_DRIVER') ?: 'file', // file or redis
    'cookie' => 'exora_session',
    'path' => '/',
    'same_site' => 'Lax',
    'secure' => env('SESSION_SECURE') /* null = automatic */,
    'lifetime' => (int) (env('SESSION_LIFETIME') ?: 120),
    // Minutes after sign-in when the session ends, however active. 0 = never.
    'absolute_lifetime' => 10080,
    'files' => __DIR__ . '/../storage/sessions',
];
