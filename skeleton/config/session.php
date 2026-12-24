<?php

return [
    'driver' => env('SESSION_DRIVER') ?: 'file', // file or redis
    'cookie' => 'exora_session',
    'path' => '/',
    'same_site' => 'Lax',
    'secure' => env('SESSION_SECURE') /* null = automatic */,
    'lifetime' => (int) (env('SESSION_LIFETIME') ?: 120),
    'files' => __DIR__ . '/../storage/sessions',
];
