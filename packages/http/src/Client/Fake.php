<?php

declare(strict_types=1);

namespace Exora\Http\Client;

/**
 * Stands in for the network in tests, and remembers what was asked.
 */
class Fake
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string}> */
    private array $sent = [];

    /**
     * @param array<string, Response|array<mixed>|string|int> $answers
     */
    public function __construct(private readonly array $answers = [])
    {
    }

    /**
     * @param array<string, string> $headers
     */
    public function handle(string $method, string $url, array $headers, string $body): Response
    {
        $this->sent[] = compact('method', 'url', 'headers', 'body');

        foreach ($this->answers as $pattern => $answer) {
            if (preg_match('#^' . str_replace('\*', '.*', preg_quote((string) $pattern, '#')) . '$#', $url) !== 1) {
                continue;
            }

            return match (true) {
                $answer instanceof Response => $answer,
                is_int($answer) => new Response($answer),
                is_array($answer) => new Response(200, json_encode($answer, JSON_THROW_ON_ERROR), ['content-type' => ['application/json']]),
                default => new Response(200, $answer),
            };
        }

        // A request nobody expected is a mistake in the test, not a success.
        if ($this->answers !== []) {
            throw new \RuntimeException("No fake answer for [{$method} {$url}].");
        }

        return new Response(200);
    }

    /**
     * @return list<array{method: string, url: string, headers: array<string, string>, body: string}>
     */
    public function sent(): array
    {
        return $this->sent;
    }
}
