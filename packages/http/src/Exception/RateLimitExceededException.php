<?php

declare(strict_types=1);

namespace Exora\Http\Exception;

class RateLimitExceededException extends HttpException
{
    public function __construct(string $message = 'Too Many Requests', protected int $retryAfter = 60)
    {
        parent::__construct(429, $message, null, ['Retry-After' => (string) $retryAfter]);
    }

    public function getRetryAfter(): int
    {
        return $this->retryAfter;
    }
}
