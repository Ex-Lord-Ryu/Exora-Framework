<?php

// Only used when the cache, sessions, or queue are set to "redis" (see .env),
// or by redis() in your own code.
return [
    'host' => env('REDIS_HOST') ?: '127.0.0.1',
    'port' => (int) (env('REDIS_PORT') ?: 6379),
    'username' => env('REDIS_USERNAME', ''),
    'password' => env('REDIS_PASSWORD', ''),
    'database' => (int) (env('REDIS_DB') ?: 0),
    // Keeps applications that share one server apart.
    'prefix' => env('REDIS_PREFIX') ?: 'exora:',
];
