<?php

return [
    'name' => env('APP_NAME', 'Exora'),
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    // Site address, used for links inside emails.
    'url' => env('APP_URL') ?: 'http://127.0.0.1:8000',
    'locale' => env('APP_LOCALE', 'id'),
    // Languages a visitor may switch to; each needs lang/{code}.php.
    'locales' => explode(',', (string) (env('APP_LOCALES') ?: 'id,en')),
    'key' => env('APP_KEY', ''),
    // Times shown and stored, e.g. Asia/Jakarta.
    'timezone' => env('APP_TIMEZONE') ?: 'UTC',
    // Strict types in your own PHP files, including the ones "make:" writes.
    'strict' => false,
];
