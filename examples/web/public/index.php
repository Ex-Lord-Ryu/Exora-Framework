<?php

declare(strict_types=1);

use Exora\Auth\Middleware\Authenticate;
use Exora\Auth\Middleware\Authorize;
use Exora\Auth\Middleware\RedirectIfAuthenticated;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\Router;
use Exora\Session\Middleware\StartSession;
use Exora\Session\Middleware\VerifyCsrfToken;

$app = require __DIR__ . '/../bootstrap/app.php';

$router = new Router();
$app->instance(Router::class, $router);

require __DIR__ . '/../routes/web.php';

$kernel = new HttpKernel($app, $router);

// Global middleware: session + CSRF for web routes.
$kernel->pushMiddleware(StartSession::class);
$kernel->pushMiddleware(VerifyCsrfToken::class);

// Route middleware aliases.
$kernel->aliasMiddleware([
    'auth' => Authenticate::class,
    'guest' => RedirectIfAuthenticated::class,
    'can' => Authorize::class,
]);

$request = Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
