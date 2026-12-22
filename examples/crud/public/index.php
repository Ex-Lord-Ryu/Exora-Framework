<?php

declare(strict_types=1);

use Exora\Core\Application;
use Exora\Http\Exception\Handler;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\Router;

$app = require __DIR__ . '/../bootstrap/app.php';

require_once __DIR__ . '/../app/Models/Product.php';
require_once __DIR__ . '/../app/Http/Controllers/ProductController.php';

$router = new Router();
$app->instance(Router::class, $router);

$router->get('/', fn (): array => [
    'name' => config('app.name'),
    'version' => Application::VERSION,
    'endpoints' => ['GET /products', 'GET /products/{id}', 'POST /products', 'PUT /products/{id}', 'DELETE /products/{id}'],
]);

require __DIR__ . '/../routes/api.php';

$kernel = new HttpKernel($app, $router, new Handler(debug: $app->isDebug()));

$request = Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
