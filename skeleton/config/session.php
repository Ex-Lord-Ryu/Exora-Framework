<?php

declare(strict_types=1);

return [
    'driver' => 'file',
    'cookie' => 'exora_session',
    'path' => '/',
    'same_site' => 'Lax',
    'secure' => env('SESSION_SECURE') /* null = automatic */,
    'lifetime' => (int) (env('SESSION_LIFETIME') ?: 120),
    'files' => __DIR__ . '/../storage/sessions',
];
