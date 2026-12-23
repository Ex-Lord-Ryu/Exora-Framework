<?php

declare(strict_types=1);

namespace Exora\Tests\Auth;

use Exora\Auth\AuthManager;
use Exora\Auth\AuthServiceProvider;
use Exora\Auth\Middleware\RedirectIfAuthenticated;
use Exora\Auth\SessionGuard;
use Exora\Core\Application;
use Exora\Database\DatabaseManager;
use Exora\Database\DatabaseServiceProvider;
use Exora\Database\Orm\Model;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\Session\Middleware\StartSession;
use Exora\Session\Session;
use Exora\Session\SessionServiceProvider;
use Exora\Validation\Factory;
use Exora\Validation\ValidationServiceProvider;
use PHPUnit\Framework\TestCase;

class RememberMeTest extends TestCase
{
    protected Application $app;

    protected function setUp(): void
    {
        $this->app = new Application(sys_get_temp_dir());
        $this->app->instance('config', new \Exora\Core\Config\Repository([
            'database' => ['default' => 't', 'connections' => ['t' => ['driver' => 'sqlite', 'database' => ':memory:']]],
            'session' => ['driver' => 'array'],
            'auth' => ['home' => '/dashboard'],
        ]));
        $this->app->registerProviders(DatabaseServiceProvider::class, SessionServiceProvider::class, AuthServiceProvider::class, ValidationServiceProvider::class);

        $db = $this->app->make(DatabaseManager::class);
        $this->assertInstanceOf(DatabaseManager::class, $db);
        Model::setConnectionResolver($db);
        $db->connection()->statement('create table users (id integer primary key autoincrement, name text, email text, password text, remember_token text, api_token text, created_at text, updated_at text)');
        $migration = require dirname(__DIR__, 2) . '/examples/web/database/migrations/2026_12_23_000003_create_remember_tokens_table.php';
        \Exora\Database\Schema::setManager($db);
        $migration->up();
        $db->connection()->table('users')->insert(['name' => 'A', 'email' => 'a@test.test', 'password' => password_hash('secret123', PASSWORD_BCRYPT, ['cost' => 4])]);
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
    }

    public function test_remember_cookie_logs_in_after_the_session_is_gone(): void
    {
        $token = $this->loginAndGetCookie();

        // Only the hash is stored.
        $row = $this->db()->table('remember_tokens')->first();
        $this->assertNotNull($row);
        $this->assertSame(hash('sha256', $token), $row['token_hash']);

        [$guard] = $this->visit(['exora_remember' => $token]);
        $this->assertSame(1, (int) $guard->id());
    }

    public function test_logout_password_change_and_expiry_end_the_remembered_login(): void
    {
        $token = $this->loginAndGetCookie();
        [$guard, $response] = $this->visit(['exora_remember' => $token], fn (SessionGuard $g) => $g->logout());
        $this->assertStringContainsString('exora_remember=;', implode("\n", $response->getHeader('Set-Cookie')));
        $this->assertSame(0, $this->db()->table('remember_tokens')->count());

        $token = $this->loginAndGetCookie();
        $this->db()->table('users')->where('id', '=', 1)->update(['password' => 'changed']);
        [$guard] = $this->visit(['exora_remember' => $token]);
        $this->assertNull($guard->user());

        $this->db()->table('users')->where('id', '=', 1)->update(['password' => password_hash('secret123', PASSWORD_BCRYPT, ['cost' => 4])]);
        $token = $this->loginAndGetCookie();
        $this->db()->table('remember_tokens')->update(['expires_at' => time() - 1]);
        [$guard] = $this->visit(['exora_remember' => $token]);
        $this->assertNull($guard->user());
    }

    public function test_guest_middleware_redirects_a_logged_in_user(): void
    {
        $token = $this->loginAndGetCookie();
        $this->freshRequestState();
        $request = Request::create('/login', 'GET', [], ['exora_remember' => $token]);

        $response = (new StartSession($this->app))->handle($request, fn (Request $r) => (new RedirectIfAuthenticated($this->app))->handle($r, fn () => Response::make('login form')));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/dashboard', $response->getHeaderLine('Location'));
    }

    public function test_current_password_rule(): void
    {
        $factory = $this->app->make(Factory::class);
        $this->assertInstanceOf(Factory::class, $factory);
        $this->freshRequestState();
        $this->assertTrue($factory->make(['p' => 'secret123'], ['p' => 'current_password'])->fails(), 'guest');

        $this->guard()->loginUsingId(1);
        $this->assertTrue($factory->make(['p' => 'secret123'], ['p' => 'current_password'])->passes());
        $this->assertTrue($factory->make(['p' => 'wrong'], ['p' => 'current_password'])->fails());
    }

    protected function loginAndGetCookie(): string
    {
        [, $response] = $this->visit([], function (SessionGuard $guard): void {
            $this->assertTrue($guard->attempt(['email' => 'a@test.test', 'password' => 'secret123'], true));
        });

        $cookies = implode("\n", $response->getHeader('Set-Cookie'));
        $this->assertMatchesRegularExpression('/exora_remember=([a-f0-9]{64});.*HttpOnly; SameSite=Lax/', $cookies);
        $this->assertSame(1, preg_match('/exora_remember=([a-f0-9]{64})/', $cookies, $m));

        return $m[1] ?? '';
    }

    /**
     * One request: a new session and a new guard.
     *
     * @param array<string, string> $cookies
     * @return array{0: SessionGuard, 1: \Psr\Http\Message\ResponseInterface}
     */
    protected function visit(array $cookies, ?\Closure $action = null): array
    {
        $this->freshRequestState();
        $guard = null;
        $response = (new StartSession($this->app))->handle(
            Request::create('/', 'GET', [], $cookies),
            function () use (&$guard, $action): Response {
                $guard = $this->guard();
                $guard->user();

                if ($action !== null) {
                    $action($guard);
                }

                return Response::make('ok');
            },
        );
        $this->assertInstanceOf(SessionGuard::class, $guard);

        return [$guard, $response];
    }

    protected function freshRequestState(): void
    {
        $config = $this->app->make(\Exora\Session\SessionConfig::class);
        $store = $this->app->make(\Exora\Session\SessionStore::class);
        $session = new Session($store, $config);
        $this->app->instance(Session::class, $session);
        $this->app->instance(\Exora\Auth\SessionGuardStore::class, new \Exora\Auth\SessionStoreAdapter($session));
        $manager = $this->app->make(AuthManager::class);
        $this->assertInstanceOf(AuthManager::class, $manager);
        $manager->forgetGuards();
    }

    protected function guard(): SessionGuard
    {
        $manager = $this->app->make(AuthManager::class);
        $this->assertInstanceOf(AuthManager::class, $manager);
        $guard = $manager->guard('session');
        $this->assertInstanceOf(SessionGuard::class, $guard);

        return $guard;
    }

    protected function db(): \Exora\Database\Connection
    {
        $db = $this->app->make(DatabaseManager::class);
        $this->assertInstanceOf(DatabaseManager::class, $db);

        return $db->connection();
    }
}
