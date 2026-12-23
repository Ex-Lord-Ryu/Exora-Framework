<?php

declare(strict_types=1);

namespace Exora\Tests\Auth;

use Exora\Auth\Authenticatable;
use Exora\Auth\AuthenticationException;
use Exora\Auth\AuthManager;
use Exora\Auth\AuthorizationException;
use Exora\Auth\DatabaseUserProvider;
use Exora\Auth\Gate;
use Exora\Auth\Hash;
use Exora\Auth\Middleware\Authenticate;
use Exora\Auth\SessionGuard;
use Exora\Auth\SessionGuardStore;
use Exora\Auth\TokenGuard;
use Exora\Auth\UserProvider;
use Exora\Core\Application;
use Exora\Core\Config\Repository;
use Exora\Core\Crypto\Encrypter;
use Exora\Database\DatabaseManager;
use Exora\Database\Orm\Model;
use Exora\Http\Request;
use Exora\Http\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class InMemoryGuardStore implements SessionGuardStore
{
    /** @var array<string, mixed> */
    public array $data = [];

    public int $regenerations = 0;

    public int $invalidations = 0;

    public function get(string $key): mixed
    {
        return $this->data[$key] ?? null;
    }

    public function put(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function forget(string $key): void
    {
        unset($this->data[$key]);
    }

    public function regenerate(): void
    {
        $this->regenerations++;
    }

    public function invalidate(): void
    {
        $this->invalidations++;
        $this->data = [];
    }

    public function rememberUser(mixed $id): void
    {
        $this->data['_auth_remember'] = $id;
    }

    public function forgetRemember(): void
    {
        unset($this->data['_auth_remember']);
    }

    public function getRememberedId(): mixed
    {
        return $this->data['_auth_remember'] ?? null;
    }
}

class PolicyPost
{
    public function __construct(public int $userId)
    {
    }
}

class PolicyPostPolicy
{
    public function update(?Authenticatable $user, PolicyPost $post): bool
    {
        return $user !== null && $user->getAuthIdentifier() == $post->userId;
    }

    public function delete(?Authenticatable $user): bool
    {
        return $user !== null && $user->getAuthIdentifier() == 1;
    }
}

class AuthTest extends TestCase
{
    protected DatabaseManager $manager;

    protected DatabaseUserProvider $provider;

    protected function setUp(): void
    {
        $this->manager = new DatabaseManager([
            'default' => 'test',
            'connections' => ['test' => ['driver' => 'sqlite', 'database' => ':memory:']],
        ]);

        $connection = $this->manager->connection();
        $connection->statement('create table users (id integer primary key autoincrement, name text, email text unique, password text, remember_token text, api_token text, created_at datetime, updated_at datetime)');

        Model::setConnectionResolver($this->manager);
        $this->provider = new DatabaseUserProvider($connection, 'users');
        $this->provider->create(['name' => 'Alice', 'email' => 'alice@test.test', 'password' => 'secret123']);
        $this->provider->create(['name' => 'Bob', 'email' => 'bob@test.test', 'password' => 'password456']);

        Application::setInstance(null);
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
    }

    public function test_hash_uses_argon2id_or_bcrypt_and_verifies(): void
    {
        $hash = Hash::make('secret123');

        $this->assertNotSame('secret123', $hash);
        $this->assertTrue(Hash::check('secret123', $hash));
        $this->assertFalse(Hash::check('wrong', $hash));
        $this->assertFalse(Hash::needsRehash($hash));
    }

    public function test_session_guard_attempt_login_check_logout(): void
    {
        $store = new InMemoryGuardStore();
        $guard = new SessionGuard($this->provider, $store);

        $this->assertTrue($guard->guest());
        $this->assertFalse($guard->check());
        $this->assertNull($guard->user());

        $this->assertFalse($guard->attempt(['email' => 'alice@test.test', 'password' => 'wrong']));
        $this->assertFalse($guard->check());

        $this->assertTrue($guard->attempt(['email' => 'alice@test.test', 'password' => 'secret123']));
        $this->assertTrue($guard->check());
        $this->assertSame(1, $guard->id());
        $this->assertSame(1, $store->regenerations, 'Session id must regenerate on login');

        $guard->logout();
        $this->assertTrue($guard->guest());
        $this->assertSame(1, $store->invalidations);
    }

    public function test_session_guard_remembers_user_and_restores_on_next_request(): void
    {
        $store = new InMemoryGuardStore();
        $guard = new SessionGuard($this->provider, $store);
        $guard->attempt(['email' => 'alice@test.test', 'password' => 'secret123'], remember: true);

        // Without a token repository nothing is remembered; RememberMeTest covers the rest.
        $this->assertNull($store->getRememberedId());

        $next = new SessionGuard($this->provider, $store);
        $this->assertTrue($next->check());
        $this->assertSame(1, $next->id());
    }

    public function test_login_using_id_and_set_user(): void
    {
        $store = new InMemoryGuardStore();
        $guard = new SessionGuard($this->provider, $store);

        $user = $guard->loginUsingId(2);
        $this->assertNotNull($user);
        $this->assertSame(2, $guard->id());
        $this->assertNull($guard->loginUsingId(999));
    }

    public function test_token_guard_with_bearer_token(): void
    {
        $alice = $this->provider->retrieveById(1);
        $this->assertNotNull($alice);
        $plain = $this->provider->createToken($alice);

        $request = Request::create('/api/me', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $plain]);
        $guard = new TokenGuard($this->provider, $request);

        $this->assertTrue($guard->check());
        $this->assertSame(1, $guard->id());

        $badRequest = Request::create('/api/me', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer invalid']);
        $bad = new TokenGuard($this->provider, $badRequest);
        $this->assertFalse($bad->check());
    }

    public function test_gate_define_allows_and_authorize(): void
    {
        $alice = $this->provider->retrieveById(1);
        $gate = new Gate(fn (): ?Authenticatable => $alice);

        $gate->define('edit-post', fn (?Authenticatable $user, PolicyPost $post): bool => $user !== null && $post->userId === 1);

        $this->assertTrue($gate->allows('edit-post', new PolicyPost(1)));
        $this->assertTrue($gate->denies('edit-post', new PolicyPost(2)));
        $this->assertFalse($gate->allows('unknown'));
        $this->assertTrue($gate->has('edit-post'));

        $this->expectException(AuthorizationException::class);
        $gate->authorize('edit-post', new PolicyPost(2));
    }

    public function test_gate_policy_resolution(): void
    {
        $alice = $this->provider->retrieveById(1);
        $bob = $this->provider->retrieveById(2);

        $gate = (new Gate(fn (): ?Authenticatable => $alice))->forUser($alice);
        $gate->policy(PolicyPost::class, PolicyPostPolicy::class);

        $this->assertTrue($gate->allows('update', new PolicyPost(1)));
        $this->assertFalse($gate->allows('update', new PolicyPost(2)));
        $this->assertTrue($gate->allows('delete', PolicyPost::class));

        $bobGate = $gate->forUser($bob);
        $this->assertFalse($bobGate->allows('delete', PolicyPost::class));
    }

    public function test_authenticate_middleware_blocks_guests_and_allows_users(): void
    {
        $store = new InMemoryGuardStore();
        $store->put('_auth_id', 1);

        $app = $this->makeApp($store);
        $middleware = new Authenticate($app);

        $response = $middleware->handle(Request::create('/', 'GET'), fn (ServerRequestInterface $r): ResponseInterface => Response::make('welcome'));
        $this->assertSame('welcome', (string) $response->getBody());

        $guestApp = $this->makeApp(new InMemoryGuardStore());
        $guestMiddleware = new Authenticate($guestApp);

        $this->expectException(AuthenticationException::class);
        $guestMiddleware->handle(Request::create('/', 'GET'), fn (): ResponseInterface => Response::make('never'));
    }

    public function test_encrypter_round_trip_and_tamper_detection(): void
    {
        $encrypter = new Encrypter(Encrypter::generateKey());
        $payload = $encrypter->encrypt(['id' => 5, 'role' => 'admin']);

        $this->assertNotSame('', $payload);
        $this->assertSame(['id' => 5, 'role' => 'admin'], $encrypter->decrypt($payload));

        $tampered = substr($payload, 0, -4) . 'AAAA';
        $this->assertNull($encrypter->decrypt($tampered));

        $this->expectException(\RuntimeException::class);
        $encrypter->decryptOrFail($tampered);
    }

    public function test_encrypter_rejects_invalid_key(): void
    {
        $this->expectException(\RuntimeException::class);
        new Encrypter('not-a-valid-key');
    }

    public function test_rate_limiter_hits_and_blocks(): void
    {
        $limiter = new \Exora\Auth\RateLimiter();

        $this->assertFalse($limiter->tooManyAttempts('login:1', 3));
        $limiter->hit('login:1');
        $limiter->hit('login:1');
        $this->assertSame(2, $limiter->attempts('login:1'));
        $this->assertFalse($limiter->tooManyAttempts('login:1', 3));

        $limiter->hit('login:1');
        $this->assertTrue($limiter->tooManyAttempts('login:1', 3));
        $this->assertGreaterThan(0, $limiter->availableIn('login:1'));

        $limiter->clear('login:1');
        $this->assertFalse($limiter->tooManyAttempts('login:1', 3));
    }

    protected function makeApp(SessionGuardStore $store): Application
    {
        $base = sys_get_temp_dir() . '/exora-auth-' . uniqid();
        mkdir($base, 0775, true);

        $app = new Application($base);
        $app->instance('config', new Repository([
            'app' => ['env' => 'testing', 'debug' => true],
            'auth' => ['default' => 'session'],
        ]));
        $app->instance(UserProvider::class, $this->provider);
        $app->instance(SessionGuardStore::class, $store);
        $app->singleton(AuthManager::class, fn (Application $a): AuthManager => new AuthManager($a));
        $app->singleton(Gate::class, fn (Application $a): Gate => new Gate(fn () => null));

        return $app;
    }
}
