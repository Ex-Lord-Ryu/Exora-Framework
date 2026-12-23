<?php

declare(strict_types=1);

use Exora\Auth\Middleware\Authenticate;
use Exora\Auth\Middleware\Authorize;
use Exora\Http\Exception\Handler;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\Router;
use Exora\Session\Middleware\StartSession;
use Exora\Session\Middleware\VerifyCsrfToken;

$app = require __DIR__ . '/../bootstrap/app.php';

$router = new Router();
$app->instance(Router::class, $router);

require __DIR__ . '/../routes/web.php';

$kernel = new HttpKernel($app, $router, new Handler(debug: $app->isDebug()));

// Global middleware: session + CSRF for web routes.
$kernel->pushMiddleware(StartSession::class);
$kernel->pushMiddleware(VerifyCsrfToken::class);

// Route middleware aliases.
$kernel->aliasMiddleware([
    'auth' => Authenticate::class,
    'can' => Authorize::class,
]);

$request = Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
