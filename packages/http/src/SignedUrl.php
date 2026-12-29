<?php

declare(strict_types=1);

namespace Exora\Http;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Links nobody can alter or make up: the path and its query carry a signature
 * made with APP_KEY. For downloads, invitations, and other links sent out.
 */
class SignedUrl
{
    public function __construct(#[\SensitiveParameter] private readonly string $key)
    {
        if ($key === '') {
            throw new \RuntimeException('Signed links need APP_KEY. Run: php exora key:generate');
        }
    }

    /**
     * @param array<string, scalar> $query
     * @param int|null              $minutes null = no end date
     */
    public function make(string $path, array $query = [], ?int $minutes = null): string
    {
        $path = '/' . ltrim($path, '/');
        unset($query['signature']);

        if ($minutes !== null) {
            $query['expires'] = time() + $minutes * 60;
        }

        $query['signature'] = $this->sign($path, $query);

        return $path . '?' . http_build_query($query);
    }

    public function valid(ServerRequestInterface $request): bool
    {
        parse_str($request->getUri()->getQuery(), $query);
        $given = $query['signature'] ?? null;
        unset($query['signature']);

        if (!is_string($given) || !hash_equals($this->sign($request->getUri()->getPath(), $query), $given)) {
            return false;
        }

        return !isset($query['expires']) || (is_string($query['expires']) && (int) $query['expires'] > time());
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function sign(string $path, array $query): string
    {
        ksort($query);

        return hash_hmac('sha256', $path . '?' . http_build_query($query), 'signed-url|' . $this->key);
    }
}
