<?php

declare(strict_types=1);

namespace Exora\Auth\Middleware;

use Closure;
use Exora\Auth\AccessDeniedHttpException;
use Exora\Auth\Gate;
use Exora\Core\Container\Container;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Route middleware "can:update,post" — checks a Gate ability/policy for the
 * authenticated user. The second argument is the route parameter name holding
 * the model (resolved from the route parameters, e.g. an id).
 */
class Authorize
{
    public function __construct(
        protected Container $container,
        protected string $ability = '',
        protected string $parameter = '',
    ) {
    }

    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        $gate = $this->container->make(Gate::class);

        if (!$gate instanceof Gate) {
            throw new AccessDeniedHttpException('Gate is not available.');
        }

        $arguments = [];

        if ($this->parameter !== '') {
            $parameters = $request->getAttribute('route_parameters', []);
            $arguments[] = is_array($parameters) ? ($parameters[$this->parameter] ?? null) : null;
        }

        if ($gate->denies($this->ability, ...$arguments)) {
            throw new AccessDeniedHttpException();
        }

        return $next($request);
    }
}
