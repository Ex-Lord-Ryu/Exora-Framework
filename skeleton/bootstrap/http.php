<?php

declare(strict_types=1);

use Exora\Auth\Middleware\Authenticate;
use Exora\Auth\Middleware\RedirectIfAuthenticated;
use Exora\Core\Application;
use Exora\Http\HttpKernel;
use Exora\Http\Router\Router;
use Exora\Session\Middleware\StartSession;
use Exora\Session\Middleware\VerifyCsrfToken;

// Dipakai public/index.php dan tests/, supaya route dan middleware-nya sama.
return static function (Application $app): HttpKernel {
    $router = new Router();
    $app->instance(Router::class, $router);

    // Web routes get the session and CSRF protection; API routes get neither.
    $router->group(['middleware' => ['web']], function () use ($router): void {
        require __DIR__ . '/../routes/web.php';
    });
    require __DIR__ . '/../routes/api.php';

    $kernel = new HttpKernel($app, $router);

    $kernel->middlewareGroup('web', [
        StartSession::class,
        VerifyCsrfToken::class,
    ]);

    $kernel->aliasMiddleware([
        'auth' => Authenticate::class,
        'guest' => RedirectIfAuthenticated::class,
    ]);

    return $kernel;
};
