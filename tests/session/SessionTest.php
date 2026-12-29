<?php

declare(strict_types=1);

namespace Exora\Tests\Session;

use Exora\Core\Application;
use Exora\Core\Config\Repository;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\Session\ArraySessionStore;
use Exora\Session\Csrf;
use Exora\Session\FileSessionStore;
use Exora\Session\Middleware\StartSession;
use Exora\Session\Middleware\VerifyCsrfToken;
use Exora\Session\Session;
use Exora\Session\SessionConfig;
use Exora\Session\TokenMismatchException;
use PHPUnit\Framework\TestCase;

class SessionTest extends TestCase
{
    protected ArraySessionStore $store;

    protected SessionConfig $config;

    protected function setUp(): void
    {
        $this->store = new ArraySessionStore();
        $this->config = new SessionConfig(cookie: 'exora_session', lifetime: 60, secure: false, sameSite: 'Lax');
        Application::setInstance(null);
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
    }

    protected function newSession(): Session
    {
        return new Session($this->store, $this->config);
    }

    public function test_put_get_has_forget_and_pull(): void
    {
        $session = $this->newSession();
        $session->start(Request::create('/', 'GET'));

        $session->put('user.name', 'Alice');
        $this->assertSame('Alice', $session->get('user.name'));
        $this->assertTrue($session->has('user.name'));
        $this->assertSame('fallback', $session->get('missing', 'fallback'));

        $this->assertSame('Alice', $session->pull('user.name'));
        $this->assertFalse($session->has('user.name'));
    }

    public function test_persist_and_reload_between_requests(): void
    {
        $session = $this->newSession();
        $session->start(Request::create('/', 'GET'));
        $session->put('cart', ['item' => 1]);
        $session->save();

        $id = $session->getId();

        $next = $this->newSession();
        $next->start(Request::create('/', 'GET', [], ['exora_session' => $id]));
        $this->assertSame($id, $next->getId());
        $this->assertSame(['item' => 1], $next->get('cart'));
    }

    public function test_session_id_is_generated_and_cookie_is_httponly_samesite(): void
    {
        $session = $this->newSession();
        $session->start(Request::create('/', 'GET'));
        $session->put('x', 1);
        $session->save();

        $cookie = $session->cookieHeader();
        $this->assertStringContainsString('exora_session=' . $session->getId(), $cookie);
        $this->assertStringContainsString('HttpOnly', $cookie);
        $this->assertStringContainsString('SameSite=Lax', $cookie);
        $this->assertStringNotContainsString('Secure', $cookie);

        $secureConfig = new SessionConfig(cookie: 'exora_session', secure: true, sameSite: 'Strict');
        $secureSession = new Session($this->store, $secureConfig);
        $secureSession->start(Request::create('/', 'GET'));
        $secureSession->put('x', 1);
        $secureSession->save();
        $secureCookie = $secureSession->cookieHeader();
        $this->assertStringContainsString('Secure', $secureCookie);
        $this->assertStringContainsString('SameSite=Strict', $secureCookie);
    }

    public function test_regenerate_changes_id_and_destroys_old(): void
    {
        $session = $this->newSession();
        $session->start(Request::create('/', 'GET'));
        $session->put('a', 1);
        $session->save();
        $oldId = $session->getId();

        $session->regenerate();
        $this->assertNotSame($oldId, $session->getId());
        $this->assertSame([], $this->store->read($oldId));

        $session->save();
        $this->assertSame(1, $this->store->read($session->getId())['a'] ?? null);
    }

    public function test_invalidate_clears_data(): void
    {
        $session = $this->newSession();
        $session->start(Request::create('/', 'GET'));
        $session->put('secret', 'x');
        $session->save();
        $oldId = $session->getId();

        $session->invalidate();
        $this->assertNotSame($oldId, $session->getId());
        $this->assertNull($session->get('secret'));
        $session->save();
        $this->assertSame([], $this->store->read($oldId));
    }

    public function test_flash_data_is_available_next_request_only(): void
    {
        $session = $this->newSession();
        $session->start(Request::create('/', 'GET'));
        $session->flash('status', 'Saved!');
        $session->save();
        $id = $session->getId();

        // Next request: flash is readable.
        $second = $this->newSession();
        $second->start(Request::create('/', 'GET', [], ['exora_session' => $id]));
        $this->assertSame('Saved!', $second->get('status'));
        $second->save();

        // Request after that: flash is gone.
        $third = $this->newSession();
        $third->start(Request::create('/', 'GET', [], ['exora_session' => $id]));
        $this->assertNull($third->get('status'));
    }

    public function test_flash_errors_and_old_input(): void
    {
        $session = $this->newSession();
        $session->start(Request::create('/', 'GET'));
        $session->flashErrors(['email' => ['Invalid email']], ['email' => 'bad']);
        $session->save();
        $id = $session->getId();

        $next = $this->newSession();
        $next->start(Request::create('/', 'GET', [], ['exora_session' => $id]));
        $this->assertSame(['email' => ['Invalid email']], $next->getErrors());
        $this->assertSame(['email' => 'bad'], $next->getOldInput());
    }

    public function test_file_store_round_trip(): void
    {
        $dir = sys_get_temp_dir() . '/exora-sessions-' . uniqid();
        $store = new FileSessionStore($dir);

        $store->write('abc123', ['user' => 5], 60);
        $this->assertSame(['user' => 5], $store->read('abc123'));

        $store->destroy('abc123');
        $this->assertSame([], $store->read('abc123'));

        $store->write('old', ['x' => 1], 60);
        $files = glob($dir . '/sess_*') ?: [];
        $this->assertCount(1, $files);
        touch($files[0], time() - 7200);
        $store->gc(60);
        $this->assertSame([], $store->read('old'));

        @unlink($files[0]);
        @rmdir($dir);
    }

    public function test_csrf_token_generation_and_verification(): void
    {
        $session = $this->newSession();
        $session->start(Request::create('/', 'GET'));

        $csrf = new Csrf($session);
        $token = $csrf->token();

        $this->assertSame(64, strlen($token));
        $this->assertSame($token, $csrf->token());
        $this->assertTrue($csrf->verify($token));
        $this->assertFalse($csrf->verify('wrong-token'));
        $this->assertFalse($csrf->verify(null));
        $this->assertStringContainsString('name="_token"', $csrf->field());
        $this->assertStringContainsString($token, $csrf->field());

        $newToken = $csrf->regenerate();
        $this->assertNotSame($token, $newToken);
        $this->assertFalse($csrf->verify($token));
        $this->assertTrue($csrf->verify($newToken));
    }

    public function test_start_session_middleware_sets_cookie_and_saves(): void
    {
        $app = $this->containerWithSession();

        $middleware = new StartSession($app);
        $response = $middleware->handle(Request::create('/', 'GET'), function (Request $request): Response {
            $session = $request->getAttribute('session');
            $this->assertInstanceOf(Session::class, $session);
            $session->put('hello', 'world');

            return Response::make('ok');
        });

        $this->assertSame('ok', (string) $response->getBody());
        $cookie = $response->getHeaderLine('Set-Cookie');
        $this->assertStringContainsString('exora_session=', $cookie);
        $this->assertStringContainsString('HttpOnly', $cookie);
        $this->assertStringContainsString('SameSite=Lax', $cookie);
    }

    public function test_csrf_middleware_allows_get_and_rejects_post_without_token(): void
    {
        $app = $this->containerWithSession();
        $middleware = new VerifyCsrfToken($app);

        $ok = $middleware->handle(Request::create('/', 'GET'), fn (): Response => Response::make('get ok'));
        $this->assertSame('get ok', (string) $ok->getBody());

        $this->expectException(TokenMismatchException::class);
        $middleware->handle(Request::create('/', 'POST'), fn (): Response => Response::make('post'));
    }

    public function test_csrf_middleware_accepts_token_field_and_header(): void
    {
        $app = $this->containerWithSession();
        $middleware = new VerifyCsrfToken($app);

        // Prepare a session with a known token.
        $session = $app->make(Session::class);
        $session->start(Request::create('/', 'GET'));
        $token = (new Csrf($session))->token();
        $session->save();
        $id = $session->getId();

        $startSession = new StartSession($app);

        // New request carrying the session cookie + token in the body.
        $app->singleton(Session::class, fn (): Session => new Session($this->store, $this->config));
        $bodyRequest = Request::create('/', 'POST', ['_token' => $token], ['exora_session' => $id]);
        $response = $startSession->handle($bodyRequest, fn (Request $req): \Psr\Http\Message\ResponseInterface => $middleware->handle($req, fn (): \Psr\Http\Message\ResponseInterface => Response::make('posted')));
        $this->assertSame('posted', (string) $response->getBody());

        // Token in header.
        $app->singleton(Session::class, fn (): Session => new Session($this->store, $this->config));
        $headerRequest = Request::create('/', 'DELETE', [], ['exora_session' => $id], [], ['HTTP_X_CSRF_TOKEN' => $token]);
        $response = $startSession->handle($headerRequest, fn (Request $req): \Psr\Http\Message\ResponseInterface => $middleware->handle($req, fn (): \Psr\Http\Message\ResponseInterface => Response::make('deleted')));
        $this->assertSame('deleted', (string) $response->getBody());
    }

    public function test_csrf_middleware_except_paths(): void
    {
        $app = $this->containerWithSession();
        $middleware = new VerifyCsrfToken($app, ['api/*']);

        $response = $middleware->handle(Request::create('/api/webhook', 'POST'), fn (): Response => Response::make('webhook ok'));
        $this->assertSame('webhook ok', (string) $response->getBody());
    }

    protected function containerWithSession(): Application
    {
        $base = sys_get_temp_dir() . '/exora-session-app-' . uniqid();
        mkdir($base, 0775, true);

        $app = new Application($base);
        $app->instance('config', new Repository([
            'app' => ['env' => 'testing', 'debug' => true],
            'session' => ['driver' => 'array', 'cookie' => 'exora_session', 'lifetime' => 60, 'same_site' => 'Lax', 'secure' => false],
        ]));
        $app->instance(SessionConfig::class, $this->config);
        $app->singleton(Session::class, fn (): Session => new Session($this->store, $this->config));
        $app->singleton(Csrf::class, fn (Application $a): Csrf => new Csrf($a->make(Session::class)));

        return $app;
    }

    public function test_a_busy_session_still_ends_after_its_absolute_lifetime(): void
    {
        $store = new \Exora\Session\ArraySessionStore();
        $config = new \Exora\Session\SessionConfig(absoluteLifetime: 60);
        $id = str_repeat('a', 40);

        foreach ([30 => 'ani', 90 => null] as $minutesAgo => $expected) {
            $store->write($id, ['user' => 'ani', '_born' => time() - $minutesAgo * 60], 120);
            $session = new \Exora\Session\Session($store, $config);
            $session->start(\Exora\Http\Request::create('/', 'GET', [], ['exora_session' => $id]));

            $this->assertSame($expected, $session->get('user'), "{$minutesAgo} minutes");
        }

    }
}
