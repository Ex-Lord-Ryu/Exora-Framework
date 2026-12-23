<?php

declare(strict_types=1);

namespace Exora\Ai\Http;

class HttpException extends \RuntimeException
{
    /**
     * @param array<string, mixed> $responseBody
     */
    public function __construct(
        string $message,
        public int $status = 0,
        public array $responseBody = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }
}
