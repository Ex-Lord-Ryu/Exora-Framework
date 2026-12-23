<?php

declare(strict_types=1);

namespace Exora\Tests\Session;

use Exora\Core\Application;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\Session\Csrf;
use Exora\Session\FileSessionStore;
use Exora\Session\Middleware\StartSession;
use Exora\Session\Middleware\VerifyCsrfToken;
use Exora\Session\Session;
use Exora\Session\SessionConfig;
use Exora\Session\SessionServiceProvider;
use Exora\Session\TokenMismatchException;
use PHPUnit\Framework\TestCase;

class SessionSecurityTest extends TestCase
{
    protected string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-sec-' . uniqid();
        mkdir($this->base . '/sessions', 0775, true);
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
        array_map('unlink', glob($this->base . '/sessions/*') ?: []);
        @rmdir($this->base . '/sessions');
        @rmdir($this->base);
    }

    public function test_expired_session_is_not_readable(): void
    {
        $store = new FileSessionStore($this->base . '/sessions', 60);
        $store->write('abc', ['user' => 5], 60);
        $this->age(3601);

        $this->assertSame([], $store->read('abc'));
    }

    public function test_reading_a_session_extends_it(): void
    {
        $store = new FileSessionStore($this->base . '/sessions', 60);
        $store->write('abc', ['user' => 5], 60);
        $this->age(3000);
        $store->read('abc');
        clearstatcache();

        $this->assertGreaterThan(time() - 60, filemtime($this->files()[0]));
    }

    public function test_unknown_session_id_from_cookie_is_replaced(): void
    {
        $session = new Session(new FileSessionStore($this->base . '/sessions', 60), new SessionConfig());
        $forged = str_repeat('a', 40);
        $session->start($this->request($forged));

        $this->assertNotSame($forged, $session->getId());
    }

    public function test_middleware_collects_expired_session_files(): void
    {
        $store = new FileSessionStore($this->base . '/sessions', 60);
        $store->write('stale', ['x' => 1], 60);
        $this->age(3601);

        $app = new Application($this->base);
        $app->instance(Session::class, new Session($store, new SessionConfig(lifetime: 60)));
        $app->instance(SessionConfig::class, new SessionConfig(lifetime: 60, gcChance: 100));

        (new StartSession($app))->handle(Request::create('/', 'GET'), fn (): Response => Response::make('ok'));

        $this->assertSame([], $this->files());
    }

    public function test_csrf_token_from_cookie_alone_is_rejected(): void
    {
        $app = new Application($this->base);
        $session = new Session(new FileSessionStore($this->base . '/sessions', 60), new SessionConfig());
        $csrf = new Csrf($session);
        $app->instance(Session::class, $session);
        $app->instance(SessionConfig::class, new SessionConfig());
        $app->instance(Csrf::class, $csrf);
        $request = Request::create('/', 'POST', [], ['XSRF-TOKEN' => $csrf->token()]);

        $this->expectException(TokenMismatchException::class);
        (new VerifyCsrfToken($app))->handle($request, fn (): Response => Response::make('ok'));
    }

    public function test_cookie_is_secure_over_https(): void
    {
        $session = $this->session(['app' => ['env' => 'local']]);
        $session->start(Request::create('https://example.test/', 'GET'));

        $this->assertStringContainsString('; Secure', $session->cookieHeader());
    }

    public function test_cookie_is_secure_in_production(): void
    {
        $session = $this->session(['app' => ['env' => 'production']]);
        $session->start(Request::create('http://example.test/', 'GET'));

        $this->assertStringContainsString('; Secure', $session->cookieHeader());
    }

    public function test_cookie_is_not_secure_on_local_http_or_when_disabled(): void
    {
        $local = $this->session(['app' => ['env' => 'local']]);
        $local->start(Request::create('http://example.test/', 'GET'));
        $this->assertStringNotContainsString('; Secure', $local->cookieHeader());

        $off = $this->session(['app' => ['env' => 'production'], 'session' => ['secure' => false]]);
        $off->start(Request::create('https://example.test/', 'GET'));
        $this->assertStringNotContainsString('; Secure', $off->cookieHeader());
    }

    /**
     * @param array<string, mixed> $config
     */
    protected function session(array $config): Session
    {
        $app = new Application($this->base);
        $config['session']['driver'] = 'array';
        $app->instance('config', new \Exora\Core\Config\Repository($config));
        $app->registerProviders(SessionServiceProvider::class);
        $session = $app->make(Session::class);
        $this->assertInstanceOf(Session::class, $session);

        return $session;
    }

    protected function request(string $id): Request
    {
        return Request::create('/', 'GET', [], ['exora_session' => $id]);
    }

    /**
     * @return list<string>
     */
    protected function files(): array
    {
        return glob($this->base . '/sessions/sess_*') ?: [];
    }

    protected function age(int $seconds): void
    {
        foreach ($this->files() as $file) {
            touch($file, time() - $seconds);
        }

        clearstatcache();
    }
}
