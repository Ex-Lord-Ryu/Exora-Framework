<?php

declare(strict_types=1);

namespace Exora\Tests\Http;

use Exora\Core\Application;
use Exora\Http\Exception\Handler;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\Router;
use PHPUnit\Framework\TestCase;

class ContainerResolvedController
{
    public function __construct(protected \stdClass $dependency)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function show(): array
    {
        return ['injected' => $this->dependency->value];
    }
}

class ControllerDependencyTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::setInstance(null);
    }

    public function test_controller_constructor_dependencies_are_injected_by_container(): void
    {
        $base = sys_get_temp_dir() . '/exora-ctrl-' . uniqid();
        mkdir($base, 0775, true);

        $app = new Application($base);
        $app->instance('config', new \Exora\Core\Config\Repository(['app' => ['env' => 'testing', 'debug' => true]]));
        $app->instance('log', new class ($app) extends \Exora\Core\Log\LogManager {
            public function channel(?string $name = null): \Psr\Log\LoggerInterface
            {
                return new \Psr\Log\NullLogger();
            }
        });
        $app->instance(\stdClass::class, (object) ['value' => 'injected-dependency']);

        $router = new Router();
        $app->instance(Router::class, $router);
        $router->get('/di', [ContainerResolvedController::class, 'show']);

        $kernel = new HttpKernel($app, $router, new Handler(true));
        $response = $kernel->handle(Request::create('/di', 'GET'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('{"injected":"injected-dependency"}', (string) $response->getBody());

        rmdir($base);
    }
}
