<?php

declare(strict_types=1);

namespace Exora\Http\Exception;

class MethodNotAllowedHttpException extends HttpException
{
    /**
     * @param list<string> $allowed
     */
    public function __construct(array $allowed, string $message = 'Method Not Allowed', ?\Throwable $previous = null)
    {
        parent::__construct(405, $message, $previous, ['Allow' => implode(', ', $allowed)]);
    }
}
