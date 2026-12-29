<?php

declare(strict_types=1);

namespace Exora\Auth\Middleware;

use Closure;
use Exora\Auth\AccessDeniedHttpException;
use Exora\Auth\AuthenticationException;
use Exora\Auth\AuthManager;
use Exora\Auth\TokenGuard;
use Exora\Core\Container\Container;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * An API token that may do this. Route middleware alias: "ability:cars:write";
 * several separated by commas must all be allowed.
 */
class EnsureTokenCan
{
    /** @var list<string> */
    protected array $abilities;

    public function __construct(protected Container $container, string ...$abilities)
    {
        $this->abilities = array_values($abilities);
    }

    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        $manager = $this->container->make(AuthManager::class);
        $guard = $manager instanceof AuthManager ? $manager->guard('token') : null;

        if (!$guard instanceof TokenGuard) {
            throw new AuthenticationException('Auth manager is not available.');
        }

        if ($request instanceof \Exora\Http\Request) {
            $guard->setRequest($request);
        }

        if ($guard->guest()) {
            throw new AuthenticationException('Unauthenticated.');
        }

        foreach ($this->abilities as $ability) {
            if (!$guard->tokenCan($ability)) {
                throw new AccessDeniedHttpException('This token may not do that.');
            }
        }

        return $next($request->withAttribute('user', $guard->user()));
    }
}
