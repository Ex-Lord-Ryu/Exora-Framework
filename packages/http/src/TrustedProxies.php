<?php

declare(strict_types=1);

namespace Exora\Http;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Behind a reverse proxy or a CDN, every request seems to come from the proxy.
 * For the addresses listed as trusted, the visitor's own address is taken from
 * X-Forwarded-For; for anyone else the forwarding headers are dropped.
 *
 * With nothing listed the request is left as it came.
 */
class TrustedProxies
{
    /**
     * @param string|array<mixed> $proxies addresses or ranges (10.0.0.0/8), or "*" for whoever connects
     */
    public static function apply(ServerRequestInterface $request, string|array $proxies): ServerRequestInterface
    {
        $proxies = is_string($proxies) ? explode(',', $proxies) : $proxies;
        $proxies = array_values(array_filter(array_map(static fn (mixed $proxy): string => trim((string) $proxy), $proxies)));

        if ($proxies === []) {
            // No proxy was named, so these headers are the visitor's own words.
            return $request->withoutHeader('X-Forwarded-For')->withoutHeader('X-Forwarded-Proto');
        }

        $peer = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '');

        if (!in_array('*', $proxies, true) && !self::matches($peer, $proxies)) {
            return $request->withoutHeader('X-Forwarded-For')->withoutHeader('X-Forwarded-Proto');
        }

        $client = self::client($request->getHeaderLine('X-Forwarded-For'), $proxies);

        return $client === null ? $request : $request->withAttribute('client_ip', $client);
    }

    /**
     * Read from the right: each proxy adds the address it was reached from, so
     * only what the trusted ones added can be believed. Anything further left
     * was written by the visitor.
     *
     * @param list<string> $proxies
     */
    private static function client(string $forwarded, array $proxies): ?string
    {
        $client = null;

        foreach (array_reverse(explode(',', $forwarded)) as $address) {
            $address = trim($address);

            if (filter_var($address, FILTER_VALIDATE_IP) === false) {
                break;
            }

            $client = $address;

            if (!self::matches($address, $proxies)) {
                break;
            }
        }

        return $client;
    }

    /**
     * @param list<string> $ranges
     */
    private static function matches(string $address, array $ranges): bool
    {
        $packed = self::pack($address);

        if ($packed === null) {
            return false;
        }

        foreach ($ranges as $range) {
            [$network, $prefix] = array_pad(explode('/', $range, 2), 2, null);
            $base = self::pack((string) $network);

            if ($base === null || strlen($base) !== strlen($packed)) {
                continue;
            }

            $bits = $prefix === null ? strlen($base) * 8 : (ctype_digit($prefix) ? (int) $prefix : -1);

            if ($bits < 0 || $bits > strlen($base) * 8) {
                continue;
            }

            $bytes = intdiv($bits, 8);
            $mask = (0xff << (8 - $bits % 8)) & 0xff;

            if (substr($packed, 0, $bytes) === substr($base, 0, $bytes)
                && ($bits % 8 === 0 || (ord($packed[$bytes]) & $mask) === (ord($base[$bytes]) & $mask))) {
                return true;
            }
        }

        return false;
    }

    private static function pack(string $address): ?string
    {
        return filter_var($address, FILTER_VALIDATE_IP) === false ? null : (inet_pton($address) ?: null);
    }
}
