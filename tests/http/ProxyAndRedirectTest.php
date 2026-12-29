<?php

declare(strict_types=1);

namespace Exora\Tests\Http;

use Exora\Core\Application;
use Exora\Core\Log\FileLogger;
use Exora\Http\Redirector;
use Exora\Http\Request;
use Exora\Http\Router\Router;
use Exora\Http\TrustedProxies;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

class ProxyAndRedirectTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::setInstance(null);
    }

    /**
     * @param array<string, string> $headers
     */
    private function request(string $peer, array $headers = [], string $uri = 'http://shop.test/form'): Request
    {
        $request = new Request('GET', $uri, ['REMOTE_ADDR' => $peer]);

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $request;
    }

    private function through(Request $request, string $proxies): Request
    {
        $result = TrustedProxies::apply($request, $proxies);
        $this->assertInstanceOf(Request::class, $result);

        return $result;
    }

    public function test_forwarded_headers_are_ignored_without_a_list(): void
    {
        $request = $this->through($this->request('203.0.113.9', ['X-Forwarded-For' => '1.2.3.4', 'X-Forwarded-Proto' => 'https']), '');

        $this->assertSame('203.0.113.9', $request->ip());
        $this->assertFalse($request->secure());
    }

    public function test_a_stranger_cannot_forward_anything(): void
    {
        $request = $this->through($this->request('203.0.113.9', ['X-Forwarded-For' => '1.2.3.4', 'X-Forwarded-Proto' => 'https']), '10.0.0.0/8');

        $this->assertSame('203.0.113.9', $request->ip());
        $this->assertFalse($request->secure());
    }

    /**
     * @return iterable<string, array{string, string, string, string}> peer, list, X-Forwarded-For, visitor
     */
    public static function forwarded(): iterable
    {
        yield 'one proxy' => ['10.0.0.1', '10.0.0.1', '198.51.100.7', '198.51.100.7'];
        yield 'a range, two hops' => ['10.0.0.1', '10.0.0.0/8', '198.51.100.7, 10.9.9.9', '198.51.100.7'];
        yield 'a forged entry on the left' => ['10.0.0.1', '10.0.0.0/8', '6.6.6.6, 198.51.100.7', '198.51.100.7'];
        yield 'whoever connects' => ['192.0.2.1', '*', '6.6.6.6, 198.51.100.7', '198.51.100.7'];
        yield 'ipv6' => ['fd00::1', 'fd00::/8', '2001:db8::5', '2001:db8::5'];
        yield 'not an address' => ['10.0.0.1', '10.0.0.1', 'unknown', '10.0.0.1'];
        yield 'no header' => ['10.0.0.1', '10.0.0.1', '', '10.0.0.1'];
        yield 'a range outside' => ['10.0.1.1', '10.0.0.0/24', '198.51.100.7', '10.0.1.1'];
        yield 'a broken range is ignored' => ['10.0.0.1', '10.0.0.0/x', '198.51.100.7', '10.0.0.1'];
    }

    #[DataProvider('forwarded')]
    public function test_the_visitor_is_read_from_a_trusted_proxy(string $peer, string $list, string $header, string $visitor): void
    {
        $headers = $header === '' ? [] : ['X-Forwarded-For' => $header];

        $this->assertSame($visitor, $this->through($this->request($peer, $headers), $list)->ip());
    }

    /**
     * @return iterable<string, array{string, string}> Referer, where back() goes
     */
    public static function referers(): iterable
    {
        yield 'same site' => ['http://shop.test/cart?step=2', 'http://shop.test/cart?step=2'];
        yield 'same site over https' => ['https://SHOP.test/cart', 'https://SHOP.test/cart'];
        yield 'a path' => ['/cart', '/cart'];
        yield 'another site' => ['https://evil.test/login', '/home'];
        yield 'another port' => ['http://shop.test:8080/', '/home'];
        yield 'no scheme' => ['//evil.test/', '/home'];
        yield 'backslashes' => ['/\\evil.test', '/home'];
        yield 'user part' => ['http://shop.test@evil.test/', '/home'];
        yield 'script' => ['javascript:alert(1)', '/home'];
        yield 'nothing' => ['', '/home'];
    }

    #[DataProvider('referers')]
    public function test_back_only_returns_to_this_site(string $referer, string $expected): void
    {
        $app = new Application(sys_get_temp_dir());
        $app->instance(ServerRequestInterface::class, $this->request('127.0.0.1', $referer === '' ? [] : ['Referer' => $referer]));

        $this->assertSame($expected, (new Redirector(new Router()))->back('/home')->getHeaderLine('Location'));
    }

    public function test_old_daily_logs_are_removed_only_when_a_limit_is_set(): void
    {
        $directory = sys_get_temp_dir() . '/exora-logs-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $old = $directory . '/exora-' . date('Y-m-d', strtotime('-30 days')) . '.log';
        $recent = $directory . '/exora-' . date('Y-m-d', strtotime('-2 days')) . '.log';
        $other = $directory . '/exora-notes.log';

        foreach ([$old, $recent, $other] as $file) {
            file_put_contents($file, 'x');
        }

        (new FileLogger($directory))->info('kept');
        $this->assertFileExists($old);

        $today = (new FileLogger($directory))->path();
        unlink($today);
        (new FileLogger($directory, days: 7))->info('pruned');

        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($recent);
        $this->assertFileExists($other);
        $this->assertFileExists($today);

        array_map('unlink', glob($directory . '/*') ?: []);
        rmdir($directory);
    }
}
