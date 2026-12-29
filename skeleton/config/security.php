<?php

return [
    // Added to every response, over the framework's own. null switches one off:
    // 'X-Frame-Options' => null,
    'headers' => [
        // Scripts only from this site, so injected markup cannot run any. Add a
        // CDN here before loading a script from one.
        'Content-Security-Policy' => "script-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'self'",
    ],
    // Seconds browsers insist on HTTPS, sent in production over HTTPS. 0 = off.
    'hsts' => 31536000,
];
