<?php

return [
    // Sites allowed to call the API from a browser. Empty = none.
    'origins' => array_filter(array_map('trim', explode(',', (string) env('CORS_ORIGINS', '')))),
    'paths' => ['/api'],
    'methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
    'headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With'],
    // true only if the other site must send cookies; never works with "*".
    'credentials' => false,
    'max_age' => 600,
];
