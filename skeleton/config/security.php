<?php

return [
    // Added to every response, over the framework's own. null switches one off:
    // 'X-Frame-Options' => null,
    'headers' => [],
    // Seconds browsers insist on HTTPS, sent in production over HTTPS. 0 = off.
    'hsts' => 31536000,
];
