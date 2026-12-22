<?php

declare(strict_types=1);

namespace Exora\Http;

class ResponseFactory
{
    /**
     * @param array<string, string|list<string>> $headers
     */
    public function make(string $content = '', int $status = 200, array $headers = []): Response
    {
        return Response::make($content, $status, $headers);
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    public function json(mixed $data, int $status = 200, array $headers = [], int $options = 0): Response
    {
        return Response::json($data, $status, $headers, $options);
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    public function noContent(int $status = 204, array $headers = []): Response
    {
        return Response::noContent($status, $headers);
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    public function redirect(string $location, int $status = 302, array $headers = []): Response
    {
        return Response::redirect($location, $status, $headers);
    }

    /**
     * @param callable(resource): void $callback
     * @param array<string, string|list<string>> $headers
     */
    public function stream(callable $callback, int $status = 200, array $headers = []): Response
    {
        return Response::stream($callback, $status, $headers);
    }

    /**
     * @param iterable<string> $chunks
     * @param array<string, string|list<string>> $headers
     */
    public function eventStream(iterable $chunks, int $status = 200, array $headers = []): Response
    {
        return Response::eventStream($chunks, $status, $headers);
    }
}
