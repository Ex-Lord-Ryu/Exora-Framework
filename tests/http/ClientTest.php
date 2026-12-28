<?php

declare(strict_types=1);

namespace Exora\Tests\Http;

use Exora\Http\Client\ConnectionException;
use Exora\Http\Client\Http;
use Exora\Http\Client\RequestException;
use Exora\Http\Client\Response;
use PHPUnit\Framework\TestCase;

/**
 * Real requests against PHP's own server on this computer.
 */
class ClientTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;

    private static string $url = '';

    private static string $router = '';

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        self::$router = (string) tempnam(sys_get_temp_dir(), 'exora-http');
        file_put_contents(self::$router, <<<'PHP'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/redirect') { header('Location: /echo', true, 302); return; }
if ($path === '/broken') { http_response_code(500); echo '{"message":"boom"}'; return; }
if ($path === '/slow') { sleep(3); return; }
header('X-Two: a');
header('X-Two: b', false);
header('Content-Type: application/json');
echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'query' => $_GET,
    'type' => $_SERVER['CONTENT_TYPE'] ?? '',
    'token' => $_SERVER['HTTP_AUTHORIZATION'] ?? '',
    'body' => file_get_contents('php://input'),
]);
PHP);

        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $server = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", self::$router],
            [1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
        );
        self::assertNotFalse($server);
        self::$server = $server;
        self::$url = "http://127.0.0.1:{$port}";

        for ($i = 0; $i < 100; $i++) {
            $connection = @fsockopen('127.0.0.1', $port);

            if ($connection !== false) {
                fclose($connection);

                return;
            }

            usleep(50000);
        }

        self::fail('The test server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }

        @unlink(self::$router);
    }

    protected function tearDown(): void
    {
        Http::reset();
    }

    public function test_requests_arrive_as_written(): void
    {
        $response = Http::get(self::$url . '/echo?a=1', ['b' => 'two words'])->throw();
        $this->assertSame('GET', $response->json('method'));
        $this->assertSame(['a' => '1', 'b' => 'two words'], $response->json('query'));
        $this->assertSame('a, b', $response->header('x-two'));

        $response = Http::baseUrl(self::$url)->withToken('secret')->post('echo', ['total' => 5]);
        $this->assertSame('Bearer secret', $response->json('token'));
        $this->assertSame('application/json', $response->json('type'));
        $this->assertSame('{"total":5}', $response->json('body'));

        $response = Http::asForm()->patch(self::$url . '/echo', ['a' => 'x y']);
        $this->assertSame('PATCH', $response->json('method'));
        $this->assertSame('a=x+y', $response->json('body'));
        $this->assertSame('DELETE', Http::delete(self::$url . '/echo')->json('method'));
        $this->assertSame('', Http::head(self::$url . '/echo')->body());
        $this->assertSame('fallback', $response->json('nope.deep', 'fallback'));
    }

    public function test_redirects_are_followed_only_when_asked_and_errors_throw(): void
    {
        $this->assertSame(302, Http::get(self::$url . '/redirect')->status());
        $this->assertSame('GET', Http::followRedirects()->get(self::$url . '/redirect')->json('method'));

        $response = Http::get(self::$url . '/broken');
        $this->assertTrue($response->failed());
        $this->expectException(RequestException::class);
        $this->expectExceptionMessage('boom');
        $response->throw();
    }

    public function test_a_slow_or_absent_server_is_a_connection_error(): void
    {
        foreach ([self::$url . '/slow', 'http://127.0.0.1:1/'] as $url) {
            try {
                Http::timeout(1)->get($url);
                $this->fail($url);
            } catch (ConnectionException $e) {
                $this->assertStringContainsString($url, $e->getMessage());
            }
        }
    }

    public function test_only_web_addresses_and_clean_headers(): void
    {
        foreach (['file:///etc/passwd', 'ftp://example.test', '/relative'] as $url) {
            try {
                Http::get($url);
                $this->fail($url);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(\InvalidArgumentException::class);
        Http::withHeaders(['X-A' => "a\r\nX-B: b"]);
    }

    public function test_the_fake_answers_and_retries_do_not_repeat_a_post(): void
    {
        $fake = Http::fake([
            'https://api.test/down*' => 503,
            'https://api.test/list' => ['items' => [1, 2]],
            'https://api.test/made' => new Response(201, 'ok'),
        ]);

        $this->assertSame(2, Http::get('https://api.test/list')->json('items.1'));
        $this->assertSame(201, Http::post('https://api.test/made')->status());
        try {
            Http::get('https://other.test/');
            $this->fail('Nothing was prepared for this address.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('other.test', $e->getMessage());
        }

        $this->assertCount(3, $fake->sent());

        $this->assertSame(503, Http::retry(3, 0)->get('https://api.test/down')->status());
        $this->assertCount(6, $fake->sent());
        Http::retry(3, 0)->post('https://api.test/down', ['pay' => 1]);
        $this->assertCount(7, $fake->sent());
        Http::retry(3, 0, evenPost: true)->post('https://api.test/down');
        $this->assertCount(10, $fake->sent());
    }
}
