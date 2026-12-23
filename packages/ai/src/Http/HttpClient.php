<?php

declare(strict_types=1);

namespace Exora\Ai\Http;

/**
 * Minimal HTTP client contract so providers can be tested without real network
 * calls. The default implementation uses ext-curl.
 */
interface HttpClient
{
    /**
     * Send a JSON POST request and return the decoded JSON response.
     *
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     * @return array<string, mixed>
     */
    public function postJson(string $url, array $payload, array $headers = [], int $timeout = 60): array;

    /**
     * Send a JSON POST request and yield decoded JSON objects from a
     * server-sent-events stream as they arrive.
     *
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     * @return iterable<array<string, mixed>>
     */
    public function postJsonStream(string $url, array $payload, array $headers = [], int $timeout = 120): iterable;
}
