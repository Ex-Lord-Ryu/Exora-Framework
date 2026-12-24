<?php

return [
    'default' => env('QUEUE_CONNECTION', 'database'),

    'connections' => [
        'sync' => [
            'driver' => 'sync',
        ],

        // Server settings are in config/redis.php.
        'redis' => [
            'driver' => 'redis',
            'retry_after' => 90,
        ],

        'database' => [
            'driver' => 'database',
            'connection' => null,
            'table' => 'jobs',
            'failed_table' => 'failed_jobs',
            // Seconds before a job from a dead worker runs again; keep above the slowest job.
            'retry_after' => 90,
        ],
    ],
];
