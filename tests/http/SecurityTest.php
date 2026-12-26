<?php

declare(strict_types=1);

namespace Exora\Tests\Http;

use Exora\Console\Commands\DownCommand;
use Exora\Console\Commands\UpCommand;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Core\Config\Repository;
use Exora\Core\DefaultProviders;
use Exora\Core\Support\Maintenance;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\Http\Router\Router;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

class SecurityTest extends TestCase
{
    private string $base;

    private Application $app;

    private HttpKernel $kernel;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-security-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/config', 0777, true);
        file_put_contents($this->base . '/config/app.php', "<?php\n\nreturn ['env' => 'production', 'debug' => true, 'url' => 'https://shop.test', 'locale' => 'en'];\n");

        $this->app = new Application($this->base);
        $this->app->registerProviders(DefaultProviders::all());
        $this->app->bootstrap();
        $router = new Router();
        $this->app->instance(Router::class, $router);
        $router->get('/', fn () => 'home');
        $router->get('/api/items', fn () => ['ok' => true]);
        $router->get('/framed', fn () => Response::make('x', 200, ['X-Frame-Options' => 'DENY']));
        $this->kernel = new HttpKernel($this->app, $router);
    }

    public function test_the_kernel_applies_the_list_of_trusted_proxies(): void
    {
        $this->app->make(Router::class)->get('/ip', static fn (Request $request): string => $request->ip());
        $config = $this->app->make('config');
        $this->assertInstanceOf(Repository::class, $config);
        $config->set('app.trusted_proxies', '10.0.0.1');
        $request = (new Request('GET', 'http://shop.test/ip', ['REMOTE_ADDR' => '10.0.0.1']))->withHeader('X-Forwarded-For', '198.51.100.7');

        $this->assertSame('198.51.100.7', (string) $this->kernel->handle($request)->getBody());
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);

        foreach ([...glob($this->base . '/*/*') ?: [], ...glob($this->base . '/*') ?: []] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        foreach (glob($this->base . '/*') ?: [] as $path) {
            rmdir($path);
        }

        rmdir($this->base);
    }

    public function test_every_response_has_security_headers(): void
    {
        foreach (['/', '/missing'] as $path) {
            $response = $this->send('GET', $path);
            $this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'), $path);
            $this->assertSame('SAMEORIGIN', $response->getHeaderLine('X-Frame-Options'), $path);
            $this->assertStringContainsString("frame-ancestors 'self'", $response->getHeaderLine('Content-Security-Policy'));
            // Only over HTTPS.
            $this->assertFalse($response->hasHeader('Strict-Transport-Security'));
        }

        $this->assertSame('max-age=31536000', $this->send('GET', 'https://shop.test/')->getHeaderLine('Strict-Transport-Security'));
        $this->assertSame('DENY', $this->send('GET', '/framed')->getHeaderLine('X-Frame-Options'));

        $this->config('security', ['headers' => ['X-Frame-Options' => null, 'X-Extra' => 'yes'], 'hsts' => 0]);
        $response = $this->send('GET', 'https://shop.test/');
        $this->assertFalse($response->hasHeader('X-Frame-Options'));
        $this->assertFalse($response->hasHeader('Strict-Transport-Security'));
        $this->assertSame('yes', $response->getHeaderLine('X-Extra'));
    }

    public function test_the_api_is_closed_to_other_sites_until_they_are_named(): void
    {
        $from = ['HTTP_ORIGIN' => 'https://app.test'];
        $this->assertFalse($this->send('GET', '/api/items', $from)->hasHeader('Access-Control-Allow-Origin'));

        $this->config('cors', ['origins' => ['https://app.test/'], 'credentials' => true]);
        $response = $this->send('GET', '/api/items', $from);
        $this->assertSame('https://app.test', $response->getHeaderLine('Access-Control-Allow-Origin'));
        $this->assertSame('true', $response->getHeaderLine('Access-Control-Allow-Credentials'));
        $this->assertSame('Origin', $response->getHeaderLine('Vary'));
        // Errors must be readable by the page too.
        $this->assertSame('https://app.test', $this->send('GET', '/api/nothing', $from)->getHeaderLine('Access-Control-Allow-Origin'));

        foreach (['https://evil.test', 'null', 'https://app.test.evil.test'] as $origin) {
            $this->assertFalse($this->send('GET', '/api/items', ['HTTP_ORIGIN' => $origin])->hasHeader('Access-Control-Allow-Origin'), $origin);
        }

        // Pages outside the API stay closed.
        $this->assertFalse($this->send('GET', '/', $from)->hasHeader('Access-Control-Allow-Origin'));
        $this->assertFalse($this->send('GET', '/apix', $from)->hasHeader('Access-Control-Allow-Origin'));
    }

    public function test_a_preflight_is_answered_only_for_a_named_site(): void
    {
        $this->config('cors', ['origins' => ['https://app.test']]);
        $ask = ['HTTP_ORIGIN' => 'https://app.test', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'DELETE'];

        $response = $this->send('OPTIONS', '/api/items', $ask);
        $this->assertSame(204, $response->getStatusCode());
        $this->assertStringContainsString('DELETE', $response->getHeaderLine('Access-Control-Allow-Methods'));
        $this->assertStringContainsString('Authorization', $response->getHeaderLine('Access-Control-Allow-Headers'));

        $response = $this->send('OPTIONS', '/api/items', ['HTTP_ORIGIN' => 'https://evil.test'] + $ask);
        $this->assertNotSame(204, $response->getStatusCode());
        $this->assertFalse($response->hasHeader('Access-Control-Allow-Origin'));
    }

    public function test_any_site_never_gets_credentials(): void
    {
        $this->config('cors', ['origins' => ['*'], 'credentials' => true]);
        $response = $this->send('GET', '/api/items', ['HTTP_ORIGIN' => 'https://evil.test']);

        $this->assertSame('*', $response->getHeaderLine('Access-Control-Allow-Origin'));
        $this->assertFalse($response->hasHeader('Access-Control-Allow-Credentials'));
    }

    public function test_down_shows_503_and_the_secret_address_lets_one_browser_in(): void
    {
        [$code, $output] = $this->command(new DownCommand(), '--secret=open-sesame', '--retry=120');
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('https://shop.test/open-sesame', $output);
        $this->assertStringNotContainsString('open-sesame', (string) file_get_contents($this->base . '/storage/down.json'));

        $response = $this->send('GET', '/');
        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame('120', $response->getHeaderLine('Retry-After'));
        // Debug mode must not turn this into a trace page.
        $this->assertStringNotContainsString('HttpKernel', (string) $response->getBody());
        $this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        $this->assertStringNotContainsString('trace', (string) $this->send('GET', '/api/items')->getBody());
        $this->assertSame(503, $this->send('GET', '/wrong-secret')->getStatusCode());

        $response = $this->send('GET', '/open-sesame');
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(1, preg_match('/^exora_down=([a-f0-9]{64});.*HttpOnly/', $response->getHeaderLine('Set-Cookie'), $match));
        $pass = $match[1] ?? '';
        $this->assertSame(200, $this->send('GET', '/', cookies: ['exora_down' => $pass])->getStatusCode());
        $this->assertSame(503, $this->send('GET', '/', cookies: ['exora_down' => str_repeat('a', 64)])->getStatusCode());

        // A new secret ends the old pass.
        $this->command(new DownCommand(), '--secret=another-secret');
        $this->assertSame(503, $this->send('GET', '/', cookies: ['exora_down' => $pass])->getStatusCode());

        $this->assertSame(0, $this->command(new UpCommand())[0]);
        $this->assertSame(200, $this->send('GET', '/')->getStatusCode());
        $this->assertSame(0, $this->command(new UpCommand())[0]);
    }

    public function test_a_damaged_state_file_keeps_visitors_out_and_short_secrets_are_refused(): void
    {
        $this->assertSame(1, $this->command(new DownCommand(), '--secret=abc')[0]);
        $this->assertFalse((new Maintenance($this->base))->active());

        mkdir($this->base . '/storage', 0777, true);
        file_put_contents($this->base . '/storage/down.json', '{broken');

        $this->assertSame(503, $this->send('GET', '/')->getStatusCode());
        $this->assertSame(503, $this->send('GET', '/', cookies: ['exora_down' => 'x'])->getStatusCode());
    }

    /**
     * @param array<string, mixed> $value
     */
    private function config(string $key, array $value): void
    {
        $config = $this->app->make('config');
        $this->assertInstanceOf(Repository::class, $config);
        $config->set($key, $value);
    }

    /**
     * @param array<string, string> $server
     * @param array<string, string> $cookies
     */
    private function send(string $method, string $uri, array $server = [], array $cookies = []): ResponseInterface
    {
        return $this->kernel->handle(Request::create($uri, $method, [], $cookies, [], $server));
    }

    /**
     * @return array{int, string}
     */
    private function command(DownCommand|UpCommand $command, string ...$arguments): array
    {
        $stream = fopen('php://memory', 'r+b');
        $this->assertNotFalse($stream);
        $code = $command->handle(new Input(array_values(['exora', ...$arguments])), new Output($stream));
        rewind($stream);

        return [$code, (string) stream_get_contents($stream)];
    }
}
