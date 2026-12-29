<?php

declare(strict_types=1);

namespace Exora\Http\Middleware;

use Closure;
use Exora\Core\Application;
use Exora\Http\Exception\HttpException;
use Exora\Http\SignedUrl;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Only links made with signed_url(). Route middleware alias: "signed".
 */
class ValidateSignature
{
    public function __construct(protected Application $app)
    {
    }

    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        if (!(new SignedUrl((string) $this->app->config('app.key', '')))->valid($request)) {
            throw new HttpException(403, 'This link is invalid or has expired.');
        }

        return $next($request);
    }
}
