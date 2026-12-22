<?php

declare(strict_types=1);

namespace Exora\Tests\Http;

use Closure;
use Exora\Core\Application;
use Exora\Http\Exception\Handler;
use Exora\Http\HttpKernel;
use Exora\Http\Middleware\MiddlewareInterface;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\Http\Router\Router;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class RecordingMiddleware implements MiddlewareInterface
{
    /** @var list<string> */
    public static array $events = [];

    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        self::$events[] = 'before';
        /** @var ResponseInterface $response */
        $response = $next($request);
        self::$events[] = 'after';

        return $response->withHeader('X-Middleware', 'applied');
    }
}

class HeaderAddingMiddleware
{
    public static function reset(): void
    {
        // no-op
    }

    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        $response = $next($request);

        return $response->withHeader('X-Header-Middleware', 'yes');
    }
}

class DemoController
{
    /** @return array<string, mixed> */
    public function index(): array
    {
        return ['users' => ['Alice', 'Bob']];
    }

    /** @return array<string, mixed> */
    public function show(ServerRequestInterface $request, string $user): array
    {
        return ['user' => $user, 'route' => $request->getAttribute('route')?->getName()];
    }

    public function store(): ResponseInterface
    {
        return Response::json(['created' => true], 201);
    }

    public function greet(string $name): string
    {
        return "Hello {$name}";
    }
}

class HttpKernelTest extends TestCase
{
    protected function setUp(): void
    {
        RecordingMiddleware::$events = [];
        Application::setInstance(null);
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
        \Exora\Core\Env\Dotenv::clear();
    }

    private function makeApp(bool $debug = true): Application
    {
        $base = sys_get_temp_dir() . '/exora-http-' . uniqid();
        mkdir($base, 0775, true);

        $app = new Application($base);
        $app->instance('config', new \Exora\Core\Config\Repository([
            'app' => ['env' => 'local', 'debug' => $debug, 'name' => 'Exora'],
            'logging' => ['default' => 'null'],
        ]));
        $app->singleton(Router::class, fn (): Router => new Router());
        $app->instance('log', new class ($app) extends \Exora\Core\Log\LogManager {
            public function channel(?string $name = null): \Psr\Log\LoggerInterface
            {
                return new \Psr\Log\NullLogger();
            }
        });

        return $app;
    }

    private function makeKernel(Application $app): HttpKernel
    {
        return new HttpKernel($app, $app->make(Router::class));
    }

    public function test_closure_returning_array_becomes_json(): void
    {
        $app = $this->makeApp();
        $router = $app->make(Router::class);
        $router->get('/', fn (): array => ['message' => 'Hello Exora']);

        $response = $this->makeKernel($app)->handle(Request::create('/', 'GET'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/json; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        $this->assertSame('{"message":"Hello Exora"}', (string) $response->getBody());
    }

    public function test_closure_returning_string_becomes_html(): void
    {
        $app = $this->makeApp();
        $router = $app->make(Router::class);
        $router->get('/', fn (): string => 'Hello Exora');

        $response = $this->makeKernel($app)->handle(Request::create('/', 'GET'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Hello Exora', (string) $response->getBody());
        $this->assertSame('text/html; charset=UTF-8', $response->getHeaderLine('Content-Type'));
    }

    public function test_closure_receives_request_and_route_parameters(): void
    {
        $app = $this->makeApp();
        $router = $app->make(Router::class);
        $router->get('/users/{user}', function (Request $request, string $user): array {
            return ['id' => $user, 'query' => $request->query('tab')];
        });

        $response = $this->makeKernel($app)->handle(Request::create('/users/7?tab=posts', 'GET'));

        $this->assertSame('{"id":"7","query":"posts"}', (string) $response->getBody());
    }

    public function test_controller_action_is_resolved_and_injected(): void
    {
        $app = $this->makeApp();
        $router = $app->make(Router::class);
        $router->get('/users', [DemoController::class, 'index'])->name('users.index');
        $router->get('/users/{user}', [DemoController::class, 'show'])->name('users.show');
        $router->post('/users', [DemoController::class, 'store']);
        $router->get('/greet/{name}', [DemoController::class, 'greet']);

        $kernel = $this->makeKernel($app);

        $index = $kernel->handle(Request::create('/users', 'GET'));
        $this->assertSame('{"users":["Alice","Bob"]}', (string) $index->getBody());

        $show = $kernel->handle(Request::create('/users/5', 'GET'));
        $this->assertSame('{"user":"5","route":"users.show"}', (string) $show->getBody());

        $store = $kernel->handle(Request::create('/users', 'POST'));
        $this->assertSame(201, $store->getStatusCode());
        $this->assertSame('{"created":true}', (string) $store->getBody());

        $greet = $kernel->handle(Request::create('/greet/Exora', 'GET'));
        $this->assertSame('Hello Exora', (string) $greet->getBody());
    }

    public function test_numeric_route_parameter_is_cast_to_int(): void
    {
        $app = $this->makeApp();
        $router = $app->make(Router::class);
        $router->get('/items/{id}', function (int $id): array {
            return ['type' => gettype($id), 'value' => $id];
        })->where('id', '[0-9]+');

        $response = $this->makeKernel($app)->handle(Request::create('/items/42', 'GET'));

        $this->assertSame('{"type":"integer","value":42}', (string) $response->getBody());
    }

    public function test_middleware_pipeline_order_and_global_middleware(): void
    {
        $app = $this->makeApp();
        $router = $app->make(Router::class);
        $router->get('/secure', fn (): array => ['ok' => true])
            ->middleware('record')
            ->middleware(HeaderAddingMiddleware::class);

        $kernel = $this->makeKernel($app);
        $kernel->aliasMiddleware(['record' => RecordingMiddleware::class]);
        $kernel->pushMiddleware(function (ServerRequestInterface $request, Closure $next): ResponseInterface {
            /** @var ResponseInterface $response */
            $response = $next($request);

            return $response->withHeader('X-Global', 'yes');
        });

        $response = $kernel->handle(Request::create('/secure', 'GET'));

        $this->assertSame(['before', 'after'], RecordingMiddleware::$events);
        $this->assertSame('applied', $response->getHeaderLine('X-Middleware'));
        $this->assertSame('yes', $response->getHeaderLine('X-Header-Middleware'));
        $this->assertSame('yes', $response->getHeaderLine('X-Global'));
    }

    public function test_middleware_can_short_circuit(): void
    {
        $app = $this->makeApp();
        $router = $app->make(Router::class);
        $router->get('/blocked', fn (): array => ['never' => true])->middleware('block');

        $kernel = $this->makeKernel($app);
        $kernel->aliasMiddleware(['block' => BlockMiddleware::class]);

        $response = $kernel->handle(Request::create('/blocked', 'GET'));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('{"error":"forbidden"}', (string) $response->getBody());
    }

    public function test_unknown_route_returns_404_json_when_requested(): void
    {
        $app = $this->makeApp();
        $kernel = $this->makeKernel($app);

        $response = $kernel->handle(Request::create('/missing', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('application/json; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        $payload = json_decode((string) $response->getBody(), true);
        $this->assertSame('Route [GET /missing] not found.', $payload['message']);
    }

    public function test_unknown_route_returns_404_html_by_default(): void
    {
        $app = $this->makeApp();
        $kernel = $this->makeKernel($app);

        $response = $kernel->handle(Request::create('/missing', 'GET'));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringContainsString('text/html', $response->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('Not Found', (string) $response->getBody());
    }

    public function test_wrong_method_returns_405_with_allow_header(): void
    {
        $app = $this->makeApp();
        $router = $app->make(Router::class);
        $router->get('/only-get', fn (): array => ['ok' => true]);

        $response = $this->makeKernel($app)->handle(Request::create('/only-get', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']));

        $this->assertSame(405, $response->getStatusCode());
        $this->assertSame('GET, HEAD', $response->getHeaderLine('Allow'));
    }

    public function test_exception_in_debug_mode_exposes_details(): void
    {
        $app = $this->makeApp(true);
        $router = $app->make(Router::class);
        $router->get('/boom', function (): never {
            throw new \RuntimeException('Something exploded');
        });

        $response = $this->makeKernel($app)->handle(Request::create('/boom', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']));

        $this->assertSame(500, $response->getStatusCode());
        $payload = json_decode((string) $response->getBody(), true);
        $this->assertSame('Something exploded', $payload['message']);
        $this->assertSame('RuntimeException', $payload['exception']);
        $this->assertArrayHasKey('trace', $payload);
    }

    public function test_exception_in_production_hides_internal_details(): void
    {
        $app = $this->makeApp(false);
        $router = $app->make(Router::class);
        $router->get('/boom', function (): never {
            throw new \RuntimeException('Database password leaked here');
        });

        $kernel = $this->makeKernel($app);

        $json = $kernel->handle(Request::create('/boom', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']));
        $this->assertSame(500, $json->getStatusCode());
        $this->assertStringNotContainsString('Database password', (string) $json->getBody());
        $this->assertSame('{"message":"Server Error"}', (string) $json->getBody());

        $html = $kernel->handle(Request::create('/boom', 'GET'));
        $this->assertSame(500, $html->getStatusCode());
        $this->assertStringNotContainsString('Database password', (string) $html->getBody());
        $this->assertStringNotContainsString('RuntimeException', (string) $html->getBody());
    }

    public function test_unregistered_middleware_alias_returns_500_in_debug(): void
    {
        $app = $this->makeApp(true);
        $router = $app->make(Router::class);
        $router->get('/x', fn (): array => [])->middleware('does-not-exist');

        $response = $this->makeKernel($app)->handle(Request::create('/x', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']));

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('not registered', (string) $response->getBody());
    }

    public function test_terminate_callbacks_are_invoked(): void
    {
        $app = $this->makeApp();
        $router = $app->make(Router::class);
        $router->get('/', fn (): array => ['ok' => true]);

        $kernel = $this->makeKernel($app);
        $called = false;
        $kernel->onTerminate(function () use (&$called): void {
            $called = true;
        });

        $response = $kernel->handle(Request::create('/', 'GET'));
        $kernel->terminate(Request::create('/', 'GET'), $response);

        $this->assertTrue($called);
    }

    public function test_handler_renders_for_console(): void
    {
        $handler = new Handler(true);
        $output = $handler->renderForConsole(new \RuntimeException('cli boom'));

        $this->assertStringContainsString('RuntimeException', $output);
        $this->assertStringContainsString('cli boom', $output);
    }
}

class BlockMiddleware
{
    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        return Response::json(['error' => 'forbidden'], 403);
    }
}
