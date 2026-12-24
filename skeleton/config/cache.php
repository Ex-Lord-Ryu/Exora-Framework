<?php

return [
    'default' => env('CACHE_DRIVER', 'file'),

    'stores' => [
        'file' => [
            'driver' => 'file',
            'path' => __DIR__ . '/../storage/cache',
        ],

        // Server settings are in config/redis.php.
        'redis' => [
            'driver' => 'redis',
        ],

        'array' => [
            'driver' => 'array',
        ],
    ],
];
