<?php

declare(strict_types=1);

namespace Exora\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Headers every response of the application gets. A header the response already
 * has is left alone. Change or switch off (null) one in config/security.php.
 */
class SecurityHeaders
{
    public const DEFAULTS = [
        // The browser believes the declared type instead of guessing.
        'X-Content-Type-Options' => 'nosniff',
        // No other site may put these pages in a frame.
        'X-Frame-Options' => 'SAMEORIGIN',
        // Addresses, which may hold reset tokens, are not sent to other sites.
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        // Deliberately narrow, so that scripts and styles from a CDN still work.
        'Content-Security-Policy' => "base-uri 'self'; object-src 'none'; frame-ancestors 'self'",
    ];

    /**
     * @param array<string, mixed> $headers over the defaults
     * @param int                  $hsts    seconds; 0 sends no Strict-Transport-Security
     */
    public static function apply(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $headers = [],
        int $hsts = 0,
    ): ResponseInterface {
        $all = $headers + self::DEFAULTS;
        $secure = $request->getUri()->getScheme() === 'https'
            || strtolower($request->getHeaderLine('X-Forwarded-Proto')) === 'https';

        if ($hsts > 0 && $secure) {
            $all += ['Strict-Transport-Security' => 'max-age=' . $hsts];
        }

        foreach ($all as $name => $value) {
            if (is_string($value) && $value !== '' && !$response->hasHeader($name)) {
                $response = $response->withHeader($name, $value);
            }
        }

        return $response;
    }
}
