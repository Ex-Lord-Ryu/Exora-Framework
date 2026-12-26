<?php

return [
    // file = storage/logs, stderr = terminal, null = not recorded
    'default' => env('LOG_CHANNEL') ?: 'file',

    // debug, info, notice, warning, error, critical, alert, emergency
    'level' => env('LOG_LEVEL') ?: 'debug',

    // Daily files older than this are removed. 0 = keep them all.
    'days' => (int) (env('LOG_DAYS') ?? 14),
];
