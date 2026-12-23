<?php

declare(strict_types=1);

return [
    'name' => env('APP_NAME', 'Exora'),
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    // Alamat situs, dipakai untuk tautan di dalam email.
    'url' => env('APP_URL') ?: 'http://127.0.0.1:8000',
    'locale' => env('APP_LOCALE', 'id'),
    'key' => env('APP_KEY', ''),
];
