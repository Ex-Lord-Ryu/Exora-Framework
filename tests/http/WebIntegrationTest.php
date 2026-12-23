<?php

declare(strict_types=1);

namespace Exora\Tests\Http;

use Exora\Auth\AuthServiceProvider;
use Exora\Auth\Gate;
use Exora\Core\Application;
use Exora\Database\DatabaseManager;
use Exora\Database\DatabaseServiceProvider;
use Exora\Database\Orm\Model;
use Exora\Http\Exception\Handler;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\Router;
use Exora\Session\Session;
use Exora\Session\SessionServiceProvider;
use Exora\Validation\ValidationServiceProvider;
use Exora\View\ViewServiceProvider;
use PHPUnit\Framework\TestCase;

class WebIntegrationTest extends TestCase
{
    protected string $base;

    protected Application $app;

    protected Router $router;

    protected HttpKernel $kernel;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-web-' . uniqid();
        mkdir($this->base . '/resources/views', 0775, true);
        mkdir($this->base . '/storage/views', 0775, true);
        mkdir($this->base . '/storage/sessions', 0775, true);
        mkdir($this->base . '/config', 0775, true);

        file_put_contents($this->base . '/config/app.php', "<?php return ['env' => 'testing', 'debug' => true, 'locale' => 'en', 'key' => ''];");
        file_put_contents($this->base . '/config/database.php', "<?php return ['default' => 'test', 'connections' => ['test' => ['driver' => 'sqlite', 'database' => ':memory:']]];");
        file_put_contents($this->base . '/config/session.php', "<?php return ['driver' => 'array', 'cookie' => 'exora_session', 'lifetime' => 60, 'same_site' => 'Lax', 'secure' => false];");
        file_put_contents($this->base . '/config/view.php', "<?php return ['path' => __DIR__ . '/../resources/views', 'compiled' => __DIR__ . '/../storage/views'];");
        file_put_contents($this->base . '/config/auth.php', "<?php return ['default' => 'session', 'table' => 'users'];");

        $this->app = new Application($this->base);
        $this->app->registerProviders([
            DatabaseServiceProvider::class,
            SessionServiceProvider::class,
            ValidationServiceProvider::class,
            ViewServiceProvider::class,
            AuthServiceProvider::class,
        ]);
        $this->app->bootstrap();

        $this->router = new Router();
        $this->app->instance(Router::class, $this->router);
        $this->kernel = new HttpKernel($this->app, $this->router, new Handler(true));
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
        $this->removeDirectory($this->base);
    }

    protected function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($dir);
    }

    protected function view(string $name, string $content): void
    {
        file_put_contents($this->base . '/resources/views/' . $name . '.exo.php', $content);
    }

    public function test_controller_returning_view_renders_html(): void
    {
        $this->view('hello', '<h1>Hello {{ $name }}</h1>');

        $controller = new class () {
            public function show(Request $request, string $name): \Exora\View\View
            {
                $view = view('hello', ['name' => $name]);

                return $view instanceof \Exora\View\View ? $view : $view->make('hello', ['name' => $name]);
            }
        };

        $this->router->get('/hello/{name}', [$controller, 'show']);
        $response = $this->kernel->handle(Request::create('/hello/Exora', 'GET'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('text/html; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        $this->assertSame('<h1>Hello Exora</h1>', (string) $response->getBody());
    }

    public function test_request_validate_returns_validated_data_and_throws(): void
    {
        $this->router->post('/items', function (Request $request): array {
            $data = $request->validate([
                'name' => 'required|string|min:3',
                'qty' => 'required|integer|min:1',
            ]);

            return ['validated' => $data];
        });

        $ok = $this->kernel->handle(Request::create('/items', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json'], ['name' => 'Widget', 'qty' => '5', 'extra' => 'ignored']));
        $this->assertSame(200, $ok->getStatusCode());
        $this->assertSame('{"validated":{"name":"Widget","qty":"5"}}', (string) $ok->getBody());

        $bad = $this->kernel->handle(Request::create('/items', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json'], ['name' => 'x', 'qty' => 'abc']));
        $this->assertSame(422, $bad->getStatusCode());
        $payload = json_decode((string) $bad->getBody(), true);
        $this->assertArrayHasKey('name', $payload['errors']);
        $this->assertArrayHasKey('qty', $payload['errors']);
    }

    public function test_validation_failure_on_web_redirects_with_flashed_errors(): void
    {
        $this->view('form', 'errors:{{ session()->get("_errors")["name"][0] ?? "none" }} old:{{ old("name") }}');
        $this->router->get('/form', function (): \Exora\View\View {
            $view = view('form');

            return $view instanceof \Exora\View\View ? $view : $view->make('form');
        });
        $this->router->post('/form', function (Request $request): array {
            $request->validate(['name' => 'required']);

            return ['ok' => true];
        });

        $session = $this->app->make(Session::class);
        $session->start(Request::create('/form', 'GET'));
        $session->save();
        $cookie = $session->getId();

        $response = $this->kernel->handle(Request::create('/form', 'POST', [], ['exora_session' => $cookie], [], ['HTTP_REFERER' => '/form'], ['name' => '']));
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/form', $response->getHeaderLine('Location'));

        $next = $this->kernel->handle(Request::create('/form', 'GET', [], ['exora_session' => $cookie]));
        $body = (string) $next->getBody();
        $this->assertStringContainsString('errors:The name field is required.', $body);
    }

    public function test_hidden_model_attributes_are_not_serialized(): void
    {
        $connection = $this->app->make(DatabaseManager::class)->connection();
        $connection->statement('create table accounts (id integer primary key autoincrement, name text, password text, created_at datetime, updated_at datetime)');

        $account = new class () extends Model {
            protected string $table = 'accounts';

            /** @var list<string> */
            protected array $fillable = ['name', 'password'];

            /** @var list<string> */
            protected array $hidden = ['password'];
        };

        $created = $account->newQuery()->getModel();
        $created->forceFill(['name' => 'Alice', 'password' => 'secret']);
        $created->save();

        $array = $created->toArray();
        $this->assertSame('Alice', $array['name']);
        $this->assertArrayNotHasKey('password', $array);
    }

    public function test_form_method_spoofing_and_view_method_directive(): void
    {
        $this->view('form', '@method("PUT")<form></form>');

        $html = $this->app->make(\Exora\View\ViewFactory::class)->make('form')->render();
        $this->assertStringContainsString('<input type="hidden" name="_method" value="PUT">', $html);

        $this->router->put('/items/1', fn (): array => ['updated' => true]);
        $response = $this->kernel->handle(Request::create('/items/1', 'POST', ['_method' => 'PUT']));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('{"updated":true}', (string) $response->getBody());
    }

    public function test_gate_helper_and_can_checks(): void
    {
        $gate = $this->app->make(Gate::class);
        $this->assertInstanceOf(Gate::class, $gate);
        $gate->define('view-dashboard', fn (?object $user): bool => $user !== null);

        $this->assertFalse(can('view-dashboard'));
        $this->assertTrue(cannot('view-dashboard'));
    }
}
