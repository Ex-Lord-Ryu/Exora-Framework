<?php

declare(strict_types=1);

namespace Exora\Tests\Http;

use Exora\Core\Application;
use Exora\Core\Config\Repository;
use Exora\Database\DatabaseManager;
use Exora\Database\Orm\Model;
use Exora\Http\Exception\Handler;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\Router;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

class BoundCar extends Model
{
    protected string $table = 'bound_cars';

    protected bool $timestamps = false;
}

class BindingAndThrottleTest extends TestCase
{
    private string $base = '';

    private HttpKernel $kernel;

    private Router $router;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-bind-' . bin2hex(random_bytes(6));
        mkdir($this->base);
        $app = new Application($this->base);
        $app->instance('config', new Repository(['app' => ['env' => 'testing']]));
        $app->instance(\Exora\Auth\RateLimiter::class, new \Exora\Auth\RateLimiter());
        $db = new DatabaseManager(['default' => 'main', 'connections' => ['main' => ['driver' => 'sqlite', 'database' => ':memory:']]]);
        Model::setConnectionResolver($db);
        $db->connection()->statement('create table bound_cars (id integer primary key, name text)');
        $db->connection()->table('bound_cars')->insert(['id' => 1, 'name' => 'Brio']);
        $this->router = new Router();
        $app->instance(Router::class, $this->router);
        $this->kernel = new HttpKernel($app, $this->router, new Handler(false));
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
        @rmdir($this->base);
    }

    public function test_a_model_parameter_gets_the_record_or_404(): void
    {
        $this->router->get('/cars/{car}', static fn (BoundCar $car): array => ['name' => $car->getAttribute('name')]);
        $this->router->get('/other/{id}', static fn (BoundCar $vehicle): array => ['name' => $vehicle->getAttribute('name')]);

        $this->assertSame('{"name":"Brio"}', (string) $this->send('/cars/1')->getBody());
        $this->assertSame('{"name":"Brio"}', (string) $this->send('/other/1')->getBody());

        foreach (['/cars/2', '/cars/abc', '/cars/99999999999999999999'] as $missing) {
            $this->assertSame(404, $this->send($missing)->getStatusCode(), $missing);
        }
    }

    public function test_throttle_answers_429_after_the_limit(): void
    {
        $this->router->get('/ping/{id}', static fn (): array => [])->middleware('throttle:2,1');

        $first = $this->send('/ping/1');
        $this->assertSame(['200', '1'], [(string) $first->getStatusCode(), $first->getHeaderLine('X-RateLimit-Remaining')]);
        $this->assertSame(200, $this->send('/ping/2')->getStatusCode());

        $third = $this->send('/ping/3');
        $this->assertSame(429, $third->getStatusCode());
        $this->assertGreaterThan(0, (int) $third->getHeaderLine('Retry-After'));
    }

    private function send(string $uri): ResponseInterface
    {
        return $this->kernel->handle(Request::create($uri, 'GET'));
    }
}
