<?php

declare(strict_types=1);

namespace Exora\Auth\Middleware;

use Closure;
use Exora\Auth\AccessDeniedHttpException;
use Exora\Auth\Authenticatable;
use Exora\Auth\AuthenticationException;
use Exora\Auth\EmailVerification;
use Exora\Core\Application;
use Exora\Core\Container\Container;
use Exora\Http\Request;
use Exora\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Only for accounts whose e-mail address is confirmed. Route middleware alias:
 * "verified", after "auth". Lets everyone through while config
 * "auth.verify_email" is off.
 */
class EnsureEmailIsVerified
{
    public function __construct(protected Container $container)
    {
    }

    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        $verification = $this->container->make(EmailVerification::class);

        if (!$verification instanceof EmailVerification || !$verification->enabled()) {
            return $next($request);
        }

        $user = $request->getAttribute('user');

        if (!$user instanceof Authenticatable) {
            throw new AuthenticationException('Unauthenticated.');
        }

        if ($verification->isVerified($user)) {
            return $next($request);
        }

        if ($request instanceof Request && $request->expectsJson()) {
            throw new AccessDeniedHttpException('Your e-mail address is not verified.');
        }

        $app = Application::getInstance();

        return Response::redirect((string) ($app?->config('auth.verify_path', '/email/verify') ?? '/email/verify'));
    }
}
