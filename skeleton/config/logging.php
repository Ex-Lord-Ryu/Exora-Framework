<?php

declare(strict_types=1);

return [
    // file = storage/logs, stderr = terminal, null = tidak dicatat
    'default' => env('LOG_CHANNEL') ?: 'file',

    // debug, info, notice, warning, error, critical, alert, emergency
    'level' => env('LOG_LEVEL') ?: 'debug',
];
