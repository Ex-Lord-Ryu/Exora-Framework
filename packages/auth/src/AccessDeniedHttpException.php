<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Http\Exception\HttpException;

class AccessDeniedHttpException extends HttpException
{
    public function __construct(string $message = 'This action is unauthorized.', ?\Throwable $previous = null)
    {
        parent::__construct(403, $message, $previous);
    }
}
