<?php

declare(strict_types=1);

return [
    'default' => 'local',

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
    ],
];
