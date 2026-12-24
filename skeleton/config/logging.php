<?php

declare(strict_types=1);

return [
    // file = storage/logs, stderr = terminal, null = not recorded
    'default' => env('LOG_CHANNEL') ?: 'file',

    // debug, info, notice, warning, error, critical, alert, emergency
    'level' => env('LOG_LEVEL') ?: 'debug',
];
