<?php

use Exora\Auth\Middleware\Authenticate;
use Exora\Auth\Middleware\ConfirmPassword;
use Exora\Auth\Middleware\EnsureUserIsAdmin;
use Exora\Auth\Middleware\EnsureEmailIsVerified;
use Exora\Auth\Middleware\EnsureTokenCan;
use Exora\Auth\Middleware\RedirectIfAuthenticated;
use Exora\Core\Application;
use Exora\Http\Middleware\ValidateSignature;
use Exora\Http\HttpKernel;
use Exora\Http\Router\Router;
use Exora\Session\Middleware\StartSession;
use Exora\Session\Middleware\VerifyCsrfToken;

// Used by public/index.php and tests/, so both get the same routes and middleware.
return static function (Application $app): HttpKernel {
    $router = new Router();
    $app->instance(Router::class, $router);

    // "php exora route:cache" writes the file; without it the routes are read here.
    $router->load(__DIR__ . '/cache/routes.php', function () use ($router): void {
        // Web routes get the session and CSRF protection; API routes get neither.
        $router->group(['middleware' => ['web']], function () use ($router): void {
            require __DIR__ . '/../routes/web.php';
        });
        require __DIR__ . '/../routes/api.php';
    });

    $kernel = new HttpKernel($app, $router);

    $kernel->middlewareGroup('web', [
        StartSession::class,
        VerifyCsrfToken::class,
    ]);

    $kernel->aliasMiddleware([
        'admin' => EnsureUserIsAdmin::class,
        'ability' => EnsureTokenCan::class,
        'auth' => Authenticate::class,
        'confirm' => ConfirmPassword::class,
        'signed' => ValidateSignature::class,
        'guest' => RedirectIfAuthenticated::class,
        'verified' => EnsureEmailIsVerified::class,
    ]);

    return $kernel;
};
