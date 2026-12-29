<?php

declare(strict_types=1);

namespace Exora\Auth\Middleware;

use Closure;
use Exora\Auth\AuthenticationException;
use Exora\Core\Application;
use Exora\Http\Response;
use Exora\Session\Session;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Asks for the password again before a sensitive page. Route middleware alias:
 * "confirm", after "auth". It holds for "auth.confirm_minutes" minutes.
 */
class ConfirmPassword
{
    public const KEY = 'auth.confirmed';

    public function __construct(protected Application $app)
    {
    }

    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        $user = $request->getAttribute('user');
        $session = $this->app->make(Session::class);

        if (!$user instanceof \Exora\Auth\Authenticatable || !$session instanceof Session) {
            throw new AuthenticationException('The "confirm" middleware comes after "auth" on a web route.');
        }

        $confirmed = (array) $session->get(self::KEY, []);
        $minutes = (int) $this->app->config('auth.confirm_minutes', 15);

        if (($confirmed['user'] ?? null) === (string) $user->getAuthIdentifier() && time() - (int) ($confirmed['at'] ?? 0) < $minutes * 60) {
            return $next($request);
        }

        // Only a page can be returned to; a sent form has to be sent again.
        if ($request->getMethod() === 'GET') {
            $query = $request->getUri()->getQuery();
            $session->put('auth.intended', $request->getUri()->getPath() . ($query === '' ? '' : '?' . $query));
        }

        return Response::redirect('/confirm-password');
    }
}
