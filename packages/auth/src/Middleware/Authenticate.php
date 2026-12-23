<?php

declare(strict_types=1);

namespace Exora\Auth\Middleware;

use Closure;
use Exora\Auth\AuthenticationException;
use Exora\Auth\AuthManager;
use Exora\Auth\TokenGuard;
use Exora\Core\Container\Container;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Requires an authenticated user. Route middleware alias: "auth", optionally
 * "auth:token" to use the token guard.
 */
class Authenticate
{
    public function __construct(
        protected Container $container,
        protected ?string $guard = null,
    ) {
    }

    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        $manager = $this->container->make(AuthManager::class);

        if (!$manager instanceof AuthManager) {
            throw new AuthenticationException('Auth manager is not available.');
        }

        $guard = $manager->guard($this->guard);

        if ($guard instanceof TokenGuard && $request instanceof \Exora\Http\Request) {
            $guard->setRequest($request);
        }

        if ($guard->guest()) {
            throw new AuthenticationException('Unauthenticated.');
        }

        return $next($request->withAttribute('user', $guard->user()));
    }
}
