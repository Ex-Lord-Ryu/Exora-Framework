<?php

declare(strict_types=1);

namespace Exora\Http\Client;

/**
 * A 4xx or 5xx answer, from Response::throw().
 */
class RequestException extends \RuntimeException
{
    public function __construct(public readonly Response $response)
    {
        // Only the start: the whole body may hold secrets, and this is logged.
        parent::__construct('HTTP ' . $response->status() . ': ' . substr($response->body(), 0, 200), $response->status());
    }
}
