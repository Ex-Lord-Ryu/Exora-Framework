<?php

declare(strict_types=1);

namespace Exora\Tests\Http;

use Exora\Core\Application;
use Exora\Http\Exception\Handler;
use Exora\Http\Exception\ValidationException;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\Router;
use Exora\Session\SessionServiceProvider;
use Exora\Session\TokenMismatchException;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

class MiddlewareGroupTest extends TestCase
{
    protected Application $app;

    protected function setUp(): void
    {
        $this->app = new Application(sys_get_temp_dir());
        $this->app->instance('config', new \Exora\Core\Config\Repository(['session' => ['driver' => 'array']]));
        $this->app->registerProviders(SessionServiceProvider::class);
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
    }

    public function test_csrf_applies_to_the_web_group_only(): void
    {
        $router = new Router();
        $kernel = new HttpKernel($this->app, $router, new Handler());
        $kernel->middlewareGroup('web', [
            \Exora\Session\Middleware\StartSession::class,
            \Exora\Session\Middleware\VerifyCsrfToken::class,
        ]);
        $router->group(['middleware' => ['web']], function () use ($router): void {
            $router->post('/form', fn (): array => ['ok' => true]);
        });
        $router->post('/api/items', fn (): array => ['ok' => true]);

        $this->assertSame(419, $kernel->handle(Request::create('/form', 'POST'))->getStatusCode());

        $api = $kernel->handle(Request::create('/api/items', 'POST'));
        $this->assertSame(200, $api->getStatusCode());
        $this->assertFalse($api->hasHeader('Set-Cookie'));
    }

    public function test_api_errors_are_json_without_an_accept_header(): void
    {
        $response = (new Handler())->render(
            Request::create('/api/items', 'POST'),
            new ValidationException('Invalid.', ['name' => ['Required.']]),
        );

        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('Required.', (string) $response->getBody());
    }

    public function test_csrf_mismatch_is_not_logged_as_a_server_error(): void
    {
        $logger = new class () extends AbstractLogger {
            public int $count = 0;

            /**
             * @param array<mixed> $context
             */
            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->count++;
            }
        };
        $handler = new Handler(false, $logger);
        $request = Request::create('/form', 'POST');

        $response = $handler->render($request, new TokenMismatchException('CSRF token mismatch.'));
        $this->assertSame(419, $response->getStatusCode());
        $this->assertStringContainsString('CSRF token mismatch.', (string) $response->getBody());
        $this->assertSame(0, $logger->count);

        $handler->render($request, new \RuntimeException('boom'));
        $this->assertSame(1, $logger->count);
    }
}
