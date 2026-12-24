<?php

declare(strict_types=1);

namespace Exora\Storage;

/**
 * AWS Signature Version 4 for S3 and services that speak it.
 */
class SignatureV4
{
    private const ALGORITHM = 'AWS4-HMAC-SHA256';

    public function __construct(
        private readonly string $key,
        #[\SensitiveParameter]
        private readonly string $secret,
        private readonly string $region,
    ) {
    }

    /**
     * @param string                $url     with path and query already encoded
     * @param array<string, string> $headers others to sign along
     *
     * @return array<string, string> the headers to send
     */
    public function sign(string $method, string $url, string $body, array $headers = [], ?int $time = null): array
    {
        $date = gmdate('Ymd\THis\Z', $time ?? time());
        $hash = hash('sha256', $body);
        $headers += ['x-amz-content-sha256' => $hash, 'x-amz-date' => $date];

        $signed = ['host' => $this->host($url)];

        foreach ($headers as $name => $value) {
            $signed[strtolower($name)] = trim($value);
        }

        ksort($signed);
        $canonical = '';

        foreach ($signed as $name => $value) {
            $canonical .= $name . ':' . $value . "\n";
        }

        $names = implode(';', array_keys($signed));
        $signature = $this->signature($date, implode("\n", [
            $method, $this->path($url), $this->query($url), $canonical, $names, $hash,
        ]));

        return $headers + ['Authorization' => self::ALGORITHM . ' Credential=' . $this->key . '/' . $this->scope($date)
            . ',SignedHeaders=' . $names . ',Signature=' . $signature];
    }

    /**
     * An address that works by itself for a limited time.
     */
    public function presign(string $url, int $seconds, ?int $time = null): string
    {
        $date = gmdate('Ymd\THis\Z', $time ?? time());
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query([
            'X-Amz-Algorithm' => self::ALGORITHM,
            'X-Amz-Credential' => $this->key . '/' . $this->scope($date),
            'X-Amz-Date' => $date,
            'X-Amz-Expires' => $seconds,
            'X-Amz-SignedHeaders' => 'host',
        ], '', '&', PHP_QUERY_RFC3986);

        return $url . '&X-Amz-Signature=' . $this->signature($date, implode("\n", [
            'GET', $this->path($url), $this->query($url), 'host:' . $this->host($url) . "\n", 'host', 'UNSIGNED-PAYLOAD',
        ]));
    }

    private function signature(string $date, string $request): string
    {
        $key = 'AWS4' . $this->secret;

        foreach ([substr($date, 0, 8), $this->region, 's3', 'aws4_request'] as $part) {
            $key = hash_hmac('sha256', $part, $key, true);
        }

        return hash_hmac('sha256', implode("\n", [self::ALGORITHM, $date, $this->scope($date), hash('sha256', $request)]), $key);
    }

    private function scope(string $date): string
    {
        return substr($date, 0, 8) . '/' . $this->region . '/s3/aws4_request';
    }

    private function host(string $url): string
    {
        $port = parse_url($url, PHP_URL_PORT);

        return parse_url($url, PHP_URL_HOST) . ($port === null || $port === false ? '' : ':' . $port);
    }

    private function path(string $url): string
    {
        return (string) (parse_url($url, PHP_URL_PATH) ?: '/');
    }

    /**
     * Sorted by name, every part encoded, "name=" even without a value.
     */
    private function query(string $url): string
    {
        $parts = [];

        foreach (explode('&', (string) parse_url($url, PHP_URL_QUERY)) as $pair) {
            if ($pair !== '') {
                [$name, $value] = explode('=', $pair, 2) + [1 => ''];
                $parts[rawurlencode(rawurldecode($name))] = rawurlencode(rawurldecode($value));
            }
        }

        ksort($parts);

        return implode('&', array_map(static fn (string $name, string $value): string => $name . '=' . $value, array_keys($parts), $parts));
    }
}
