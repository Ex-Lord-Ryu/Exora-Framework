<?php

return [
    'default' => env('FILESYSTEM_DISK') ?: 'local',

    'disks' => [
        // Private: only your code can read these files.
        'local' => [
            'root' => __DIR__ . '/../storage/app/private',
        ],

        // Meant to be served at /storage.
        'public' => [
            'root' => __DIR__ . '/../storage/app/public',
            'url' => '/storage',
        ],

        // An S3 bucket, or a service that speaks the same API (R2, Spaces, MinIO).
        's3' => [
            'driver' => 's3',
            'key' => env('S3_KEY', ''),
            'secret' => env('S3_SECRET', ''),
            'bucket' => env('S3_BUCKET', ''),
            'region' => env('S3_REGION') ?: 'us-east-1',
            // Empty for Amazon; the service's address for the others.
            'endpoint' => env('S3_ENDPOINT', ''),
            'path_style' => env('S3_PATH_STYLE'),
            // Only for a bucket anyone may read: where its files are.
            'url' => env('S3_URL'),
            'prefix' => env('S3_PREFIX', ''),
        ],
    ],
];
