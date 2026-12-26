<?php

declare(strict_types=1);

namespace Exora\Auth\Middleware;

use Closure;
use Exora\Auth\AccessDeniedHttpException;
use Exora\Database\Orm\Model;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Only for accounts whose "role" column is "admin". Route middleware alias:
 * "admin", after "auth".
 */
class EnsureUserIsAdmin
{
    public const ROLE = 'admin';

    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        if (!self::allows($request->getAttribute('user'))) {
            throw new AccessDeniedHttpException('Administrators only.');
        }

        return $next($request);
    }

    public static function allows(mixed $user): bool
    {
        return $user instanceof Model && $user->getAttribute('role') === self::ROLE;
    }
}
