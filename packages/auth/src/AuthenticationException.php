<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Http\Exception\HttpException;

class AuthenticationException extends HttpException
{
    public function __construct(string $message = 'Unauthenticated.', ?\Throwable $previous = null)
    {
        parent::__construct(401, $message, $previous);
    }
}
