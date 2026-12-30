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

    public function test_a_made_up_token_does_not_reset_the_count(): void
    {
        $this->router->get('/guess', static fn (): array => [])->middleware('throttle:2,1');
        $statuses = [];

        foreach (['a', 'b', 'c', 'd'] as $token) {
            $statuses[] = $this->kernel->handle(Request::create('/guess', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => "Bearer {$token}"]))->getStatusCode();
        }

        $this->assertSame([200, 200, 429, 429], $statuses);
    }

    public function test_old_input_keeps_no_secrets_however_deep(): void
    {
        $method = new \ReflectionMethod(\Exora\Http\Exception\Handler::class, 'withoutSecrets');
        $clean = $method->invoke(new \Exora\Http\Exception\Handler(), [
            'name' => 'Ani', 'pin' => '1', 'card_number' => '2', 'shipping' => 'x',
            'user' => ['password' => '3', 'city' => 'Solo'], 'nik' => '4',
        ], ['NIK']);

        $this->assertSame(['name' => 'Ani', 'shipping' => 'x', 'user' => ['city' => 'Solo']], $clean);
    }

    public function test_a_signed_link_cannot_be_altered_or_outlive_its_date(): void
    {
        $signed = new \Exora\Http\SignedUrl('secret-key');
        $valid = static fn (string $url): bool => $signed->valid(Request::create($url, 'GET'));
        $link = $signed->make('/invoices/7', ['copy' => 2], 5);

        $this->assertTrue($valid($link));
        $this->assertFalse($valid(str_replace('/invoices/7', '/invoices/8', $link)));
        $this->assertFalse($valid(str_replace('copy=2', 'copy=3', $link)));
        $this->assertFalse($valid((string) preg_replace('/expires=\d+/', 'expires=9999999999', $link)));
        $this->assertFalse($valid('/invoices/7'));
        $this->assertFalse($valid($signed->make('/invoices/7', [], -1)));
        $this->assertFalse((new \Exora\Http\SignedUrl('other-key'))->valid(Request::create($link, 'GET')));
    }

    public function test_a_form_request_sees_uploaded_files(): void
    {
        $empty = new \Exora\Http\Message\UploadedFile('', '', '', 0, UPLOAD_ERR_NO_FILE);
        $path = (string) tempnam(sys_get_temp_dir(), 'exora');
        file_put_contents($path, 'hello');
        $given = new \Exora\Http\Message\UploadedFile($path, 'a.txt', 'text/plain', 5);
        $request = Request::create('/', 'POST', ['name' => 'x'], [], ['photo' => $empty, 'note' => $given]);
        $validator = static fn (array $data, array $rules): array => (new \Exora\Validation\Validator($data, $rules))->validated();
        $app = new Application($this->base);
        Application::setInstance($app);
        $app->instance('validator', $validator);

        $data = $request->validate(['name' => 'required', 'photo' => 'nullable|image', 'note' => 'required|file|mimes:txt']);

        $this->assertSame($given, $data['note'] ?? null);
        $this->assertArrayNotHasKey('photo', array_filter($data));
        unlink($path);
    }

    public function test_uploads_are_served_so_that_only_pictures_open(): void
    {
        $directory = sys_get_temp_dir() . '/exora-up-' . bin2hex(random_bytes(6));
        $app = new Application($this->base);
        $app->instance('config', new Repository(['filesystems' => ['default' => 'local', 'disks' => ['local' => ['driver' => 'local', 'root' => $directory]]]]));
        $app->instance(\Exora\Storage\StorageManager::class, new \Exora\Storage\StorageManager($app));
        Application::setInstance($app);
        storage()->put('cars/a.html', '<script>alert(1)</script>');

        $response = \Exora\Http\Uploads::response('cars/a.html', 'permit-1');

        $this->assertSame('application/octet-stream', $response->getHeaderLine('Content-Type'));
        $this->assertStringStartsWith('attachment;', $response->getHeaderLine('Content-Disposition'));
        $this->assertSame(404, \Exora\Http\Uploads::response('cars/none.png', 'x')->getStatusCode());
        // Sent from the disk, so a large file does not have to fit in memory.
        $this->assertSame('<script>alert(1)</script>', (string) $response->getBody());
        $this->assertStringEndsWith('a.html', (string) $response->getBody()->getMetadata('uri'));
        unset($response);
        \Exora\Http\Uploads::forget('cars/a.html', null);
        $this->assertFalse(storage()->exists('cars/a.html'));
        @rmdir($directory . '/cars');
        @rmdir($directory);
    }

    private function send(string $uri): ResponseInterface
    {
        return $this->kernel->handle(Request::create($uri, 'GET'));
    }
}
