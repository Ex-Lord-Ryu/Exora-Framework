<?php

declare(strict_types=1);

return [
    'default' => env('CACHE_DRIVER', 'file'),

    'stores' => [
        'file' => [
            'driver' => 'file',
            'path' => __DIR__ . '/../storage/cache',
        ],

        'array' => [
            'driver' => 'array',
        ],
    ],
];
