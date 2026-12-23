<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Stands in for route middleware when only the page itself is of interest.
 */
class PassThrough
{
    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        /** @var ResponseInterface $response */
        $response = $next($request);

        return $response;
    }
}
