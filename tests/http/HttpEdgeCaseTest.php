<?php

declare(strict_types=1);

namespace Exora\Tests\Http;

use Exora\Core\Application;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\Http\Router\Router;
use PHPUnit\Framework\TestCase;

/** H-01, H-03, and H-04 of the 1.11.0 audit. */
class HttpEdgeCaseTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::setInstance(null);
    }

    public function testTextWhereANumberIsExpectedIsNotFound(): void
    {
        $app = new Application(sys_get_temp_dir());
        $router = new Router();
        $app->instance(Router::class, $router);
        $router->get('/users/{id}', fn (int $id): string => "user {$id}");
        $router->get('/prices/{price}', fn (float $price): string => "price {$price}");
        $kernel = new HttpKernel($app, $router);
        $status = fn (string $path): int => $kernel->handle(Request::create('http://app.test' . $path))->getStatusCode();

        self::assertSame(200, $status('/users/7'));
        self::assertSame(200, $status('/users/007'));
        self::assertSame(404, $status('/users/abc'));
        self::assertSame(404, $status('/users/99999999999999999999'));
        self::assertSame(200, $status('/prices/2.5'));
        self::assertSame(404, $status('/prices/cheap'));
    }

    public function testAStreamIsWrittenOnlyWhileItIsSent(): void
    {
        $ran = 0;
        $response = Response::stream(function ($output) use (&$ran): void {
            $ran++;
            fwrite($output, 'part');
        });

        self::assertSame(0, $ran, 'written before the response was sent');

        ob_start();
        $response->sendBody();
        self::assertSame('part', ob_get_clean());

        // Code that wants to look at the body still can.
        self::assertSame('part', (string) $response->getBody());
        self::assertSame('other', (string) $response->withBody(\Exora\Http\Message\Stream::fromString('other'))->getBody());
    }

    public function testABrokenHostHeaderDoesNotStopTheRequest(): void
    {
        $server = $_SERVER;
        $_SERVER = ['HTTP_HOST' => 'a:99999999', 'REQUEST_URI' => '/home', 'REQUEST_METHOD' => 'GET', 'SERVER_NAME' => 'app.test'];

        try {
            $request = Request::capture();
        } finally {
            $_SERVER = $server;
        }

        self::assertSame('app.test', $request->getUri()->getHost());
        self::assertSame('/home', $request->getUri()->getPath());
    }
}
