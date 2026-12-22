<?php

declare(strict_types=1);

use Exora\Core\Application;
use Exora\Http\Exception\Handler;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\Router;

require __DIR__ . '/../../../vendor/autoload.php';

$app = new Application(__DIR__ . '/..');

$router = new Router();
$app->instance(Router::class, $router);

// --- routes ---------------------------------------------------------------

$router->get('/', function (Request $request): array {
    return [
        'framework' => 'Exora',
        'version' => Application::VERSION,
        'message' => 'Hello from Exora!',
    ];
})->name('home');

$router->get('/users/{user}', function (Request $request, int $user): array {
    return [
        'user' => $user,
        'path' => $request->path(),
        'query' => $request->query(),
    ];
})->where('user', '[0-9]+')->name('users.show');

$router->get('/posts/{page?}', function (string $page = '1'): array {
    return ['page' => $page];
})->where('page', '[0-9]+');

$router->group(['prefix' => 'api', 'name' => 'api.', 'middleware' => ['tag']], function () use ($router): void {
    $router->get('/ping', fn (): array => ['pong' => true])->name('ping');
    $router->get('/hello/{name}', fn (string $name): string => "Hello {$name}")->name('hello');
});

$router->get('/boom', function (): never {
    throw new RuntimeException('Example failure for debugging demo');
});

// --- kernel ---------------------------------------------------------------

$kernel = new HttpKernel($app, $router, new Handler(debug: true));
$kernel->aliasMiddleware(['tag' => TagMiddleware::class]);

$request = Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);

final class TagMiddleware
{
    public function handle(Psr\Http\Message\ServerRequestInterface $request, Closure $next): Psr\Http\Message\ResponseInterface
    {
        /** @var Psr\Http\Message\ResponseInterface $response */
        $response = $next($request);

        return $response->withHeader('X-Exora-Middleware', 'tag');
    }
}
