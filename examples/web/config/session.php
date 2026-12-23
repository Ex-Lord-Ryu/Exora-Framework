<?php

declare(strict_types=1);

return [
    'driver' => 'file',
    'cookie' => 'exora_session',
    'path' => '/',
    'same_site' => 'Lax',
    'secure' => env('SESSION_SECURE', false),
    'lifetime' => 120,
    'files' => __DIR__ . '/../storage/sessions',
];
