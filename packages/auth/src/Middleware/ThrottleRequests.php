<?php

declare(strict_types=1);

namespace Exora\Auth\Middleware;

use Closure;
use Exora\Auth\RateLimiter;
use Exora\Core\Container\Container;
use Exora\Http\Exception\HttpException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * "throttle:60,1": 60 requests a minute for each caller of a route. A caller is
 * the bearer token when there is one, otherwise the address.
 */
class ThrottleRequests
{
    public function __construct(
        protected Container $container,
        protected string $max = '60',
        protected string $minutes = '1',
    ) {
    }

    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        $limiter = $this->container->make(RateLimiter::class);

        if (!$limiter instanceof RateLimiter) {
            throw new HttpException(500, 'Rate limiting is not available.');
        }

        $max = max(1, (int) $this->max);
        $key = 'throttle:' . sha1($this->route($request) . '|' . $this->caller($request));
        $used = $limiter->hit($key, max(1, (int) round((float) $this->minutes * 60)));

        if ($used > $max) {
            throw new HttpException(429, 'Too many requests. Please try again later.', null, [
                'Retry-After' => (string) $limiter->availableIn($key),
                'X-RateLimit-Limit' => (string) $max,
                'X-RateLimit-Remaining' => '0',
            ]);
        }

        return $next($request)
            ->withHeader('X-RateLimit-Limit', (string) $max)
            ->withHeader('X-RateLimit-Remaining', (string) ($max - $used));
    }

    /**
     * The pattern, not the path: /cars/1 and /cars/2 share one count.
     */
    private function route(ServerRequestInterface $request): string
    {
        $route = $request->getAttribute('route');
        $path = is_object($route) && method_exists($route, 'uri') ? (string) $route->uri() : $request->getUri()->getPath();

        return $request->getMethod() . ' ' . $path;
    }

    /**
     * The signed-in account when "auth" ran first, else the address. Nothing the
     * sender can make up: a random Authorization header must not reset the count.
     */
    private function caller(ServerRequestInterface $request): string
    {
        $user = $request->getAttribute('user');

        if ($user instanceof \Exora\Auth\Authenticatable) {
            return 'user|' . $user->getAuthIdentifier();
        }

        return 'ip|' . ($request->getAttribute('client_ip') ?? $request->getServerParams()['REMOTE_ADDR'] ?? '');
    }
}
