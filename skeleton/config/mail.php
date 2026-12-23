<?php

declare(strict_types=1);

return [
    // "log" writes mail to storage/logs (development); "smtp" sends it.
    'driver' => env('MAIL_DRIVER') ?: 'log',

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS') ?: 'hello@example.com',
        'name' => env('MAIL_FROM_NAME') ?: env('APP_NAME', 'Exora'),
    ],

    'smtp' => [
        'host' => env('MAIL_HOST') ?: '127.0.0.1',
        'port' => (int) (env('MAIL_PORT') ?: 587),
        'username' => env('MAIL_USERNAME') ?: '',
        'password' => env('MAIL_PASSWORD') ?: '',
        // tls (STARTTLS), ssl, or none
        'encryption' => env('MAIL_ENCRYPTION') ?: 'tls',
    ],
];
