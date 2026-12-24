<?php

declare(strict_types=1);

namespace Exora\Http\Exception;

/**
 * The application is down on purpose: not an error to log or to trace.
 */
class MaintenanceException extends HttpException
{
    public function __construct(string $message, int $retry = 0)
    {
        parent::__construct(503, $message, null, $retry > 0 ? ['Retry-After' => (string) $retry] : []);
    }
}
