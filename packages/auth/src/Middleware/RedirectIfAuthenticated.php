<?php

declare(strict_types=1);

namespace Exora\Auth\Middleware;

use Closure;
use Exora\Auth\AuthManager;
use Exora\Core\Application;
use Exora\Core\Container\Container;
use Exora\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Keeps signed-in users away from login and register pages. Route middleware
 * alias: "guest". They are sent to config "auth.home" (default "/").
 */
class RedirectIfAuthenticated
{
    public function __construct(
        protected Container $container,
        protected ?string $guard = null,
    ) {
    }

    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        $manager = $this->container->make(AuthManager::class);

        if ($manager instanceof AuthManager && $manager->guard($this->guard)->check()) {
            $app = Application::getInstance();

            return Response::redirect((string) ($app?->config('auth.home', '/') ?? '/'));
        }

        return $next($request);
    }
}
