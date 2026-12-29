<?php

return [
    'name' => env('APP_NAME', 'Exora'),
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    // Site address, used for links inside emails.
    'url' => env('APP_URL') ?: 'http://127.0.0.1:8000',
    'locale' => env('APP_LOCALE', 'id'),
    // Languages a visitor may switch to; each needs lang/{code}.php.
    'locales' => explode(',', (string) (env('APP_LOCALES') ?: 'id,en')),
    'key' => env('APP_KEY', ''),
    // Proxies in front of the site (Cloudflare, a load balancer): their
    // addresses or ranges, comma separated, or "*" for whoever connects.
    'trusted_proxies' => env('TRUSTED_PROXIES', ''),
    // ISO 4217 code of the amounts shown, e.g. IDR, USD, EUR, JPY. Empty: IDR
    // when APP_LOCALE is "id", else USD.
    'currency' => env('APP_CURRENCY', ''),
    // Times shown and stored, e.g. Asia/Jakarta.
    'timezone' => env('APP_TIMEZONE') ?: 'UTC',
    // Colour theme: mono, ocean, forest, teal, amber, or orange. Visitors can
    // pick their own unless the picker is turned off.
    'theme' => env('APP_THEME') ?: 'mono',
    'theme_picker' => !in_array(env('APP_THEME_PICKER'), [false, 'false', '0', 0], true),
    // Strict types in your own PHP files, including the ones "make:" writes.
    'strict' => false,
];
