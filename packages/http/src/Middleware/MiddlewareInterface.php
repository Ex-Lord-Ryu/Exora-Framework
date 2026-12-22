<?php

declare(strict_types=1);

namespace Exora\Http\Middleware;

use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Middleware contract: handle(Request, Closure $next): Response.
 */
interface MiddlewareInterface
{
    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface;
}
