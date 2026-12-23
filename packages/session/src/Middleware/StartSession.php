<?php

declare(strict_types=1);

namespace Exora\Session\Middleware;

use Closure;
use Exora\Core\Container\Container;
use Exora\Session\Session;
use Exora\Session\SessionConfig;
use Exora\Session\SessionException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Starts the session from the request cookie, exposes it on the request as the
 * "session" attribute, persists it after the response, and sets the session
 * cookie (HttpOnly, SameSite, Secure when HTTPS).
 */
class StartSession
{
    public function __construct(protected Container $container)
    {
    }

    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        $session = $this->container->make(Session::class);

        if (!$session instanceof Session) {
            throw new SessionException('Session service is not available.');
        }

        $session->start($request);

        $config = $this->container->make(SessionConfig::class);

        if ($config instanceof SessionConfig && random_int(1, 100) <= $config->gcChance) {
            $session->collectGarbage();
        }

        $request = $request->withAttribute('session', $session);

        /** @var ResponseInterface $response */
        $response = $next($request);

        $session->save();

        $response = $response->withAddedHeader('Set-Cookie', $session->cookieHeader());

        foreach ($session->queuedCookieHeaders() as $cookie) {
            $response = $response->withAddedHeader('Set-Cookie', $cookie);
        }

        return $response;
    }
}
