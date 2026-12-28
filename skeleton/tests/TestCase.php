<?php

namespace Tests;

use Exora\Auth\Authenticatable;
use Exora\Auth\AuthManager;
use Exora\Core\Application;
use Exora\Database\DatabaseManager;
use Exora\Database\Migrations\Migrator;
use Exora\Http\Message\UploadedFile;
use Exora\Http\Request;
use Exora\Session\Session;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Psr\Http\Message\ResponseInterface;

/**
 * Runs the application without a server, on a temporary SQLite database.
 * The database in .env is never touched.
 */
abstract class TestCase extends BaseTestCase
{
    private string $database = '';

    /** @var array<string, string> */
    private array $cookies = [];

    private string $token = '';

    private ?Authenticatable $user = null;

    /** @var array<string, list<string>> */
    private array $errors = [];

    /** @var list<string> */
    private array $uploads = [];

    protected function setUp(): void
    {
        $this->database = (string) tempnam(sys_get_temp_dir(), 'exora-test');

        foreach ($this->environment() as $key => $value) {
            $_ENV[$key] = $value;
            putenv($key . '=' . $value);
        }

        $app = $this->app();
        // A cached config would ignore the environment above.
        $this->assertSame($this->database, $app->config('database.connections.sqlite.database'), 'Delete bootstrap/cache/config.php before running the tests.');

        $db = $app->make(DatabaseManager::class);
        $this->assertInstanceOf(DatabaseManager::class, $db);
        (new Migrator($db->connection(), $app->basePath('database/migrations')))->run();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->database . '-limits/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->database . '-limits');

        foreach ($this->uploads as $upload) {
            @unlink($upload);
        }

        foreach (array_keys($this->environment()) as $key) {
            unset($_ENV[$key]);
            putenv($key);
        }

        gc_collect_cycles();
        @unlink($this->database);
    }

    /**
     * @param array<string, string> $headers such as ['Referer' => '/cars']
     */
    protected function get(string $uri, array $headers = []): ResponseInterface
    {
        return $this->send('GET', $uri, [], $headers);
    }

    /**
     * Submit a form with the CSRF token of the last page opened.
     *
     * @param array<string, mixed>        $data
     * @param array<string, string>       $headers
     * @param array<string, UploadedFile> $files   made with file()
     */
    protected function post(string $uri, array $data = [], array $headers = [], array $files = []): ResponseInterface
    {
        return $this->send('POST', $uri, $data + ['_token' => $this->token], $headers, $files);
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $headers
     */
    protected function put(string $uri, array $data = [], array $headers = []): ResponseInterface
    {
        return $this->send('PUT', $uri, $data + ['_token' => $this->token], $headers);
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, string> $headers
     */
    protected function patch(string $uri, array $data = [], array $headers = []): ResponseInterface
    {
        return $this->send('PATCH', $uri, $data + ['_token' => $this->token], $headers);
    }

    /**
     * @param array<string, string> $headers
     */
    protected function delete(string $uri, array $headers = []): ResponseInterface
    {
        return $this->send('DELETE', $uri, ['_token' => $this->token], $headers);
    }

    /**
     * Call an endpoint with a JSON body.
     *
     * @param array<string, mixed>  $data
     * @param array<string, string> $headers such as ['Authorization' => 'Bearer ...']
     */
    protected function json(string $method, string $uri, array $data = [], array $headers = []): ResponseInterface
    {
        $headers += ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'X-CSRF-TOKEN' => $this->token];

        return $this->send($method, $uri, [], $headers, [], (string) json_encode($data));
    }

    /**
     * Treat the following requests as made by this user, without a login form.
     * For API routes send their token in an Authorization header instead.
     */
    protected function actingAs(Authenticatable $user): static
    {
        $this->user = $user;

        return $this;
    }

    /**
     * A file to upload: post('/import', [], [], ['sheet' => $this->file('cars.csv', "a,b\n1,2")]).
     */
    protected function file(string $name, string $content = '', string $type = 'application/octet-stream'): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'exora-upload');
        file_put_contents($path, $content);
        $this->uploads[] = $path;

        return new UploadedFile($path, $name, $type, strlen($content));
    }

    /**
     * The last form was refused for these fields (any, when none is named).
     */
    protected function assertSessionHasErrors(string ...$fields): void
    {
        $this->assertNotEmpty($this->errors, 'There are no validation errors.');

        foreach ($fields as $field) {
            $this->assertArrayHasKey($field, $this->errors);
        }
    }

    protected function assertSessionHasNoErrors(): void
    {
        $this->assertSame([], $this->errors);
    }

    /**
     * @return array<string, string>
     */
    private function environment(): array
    {
        return [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'true',
            'APP_KEY' => 'base64:' . base64_encode(str_repeat('t', 32)),
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $this->database,
            'CACHE_DRIVER' => 'array',
            'SESSION_DRIVER' => 'file',
            'QUEUE_CONNECTION' => 'sync',
            'FILESYSTEM_DISK' => 'local',
            'MAIL_DRIVER' => 'log',
            'RESET_RESPONSE_SECONDS' => '0',
            // Attempts counted in one run must not block the next.
            'RATE_LIMIT_PATH' => $this->database . '-limits',
        ];
    }

    protected function app(): Application
    {
        return require dirname(__DIR__) . '/bootstrap/app.php';
    }

    /**
     * @param array<string, mixed>        $data
     * @param array<string, string>       $headers
     * @param array<string, UploadedFile> $files
     */
    private function send(string $method, string $uri, array $data, array $headers = [], array $files = [], ?string $body = null): ResponseInterface
    {
        $app = $this->app();
        $kernel = (require dirname(__DIR__) . '/bootstrap/http.php')($app);
        $server = [];

        foreach ($headers as $name => $value) {
            $key = strtoupper(str_replace('-', '_', $name));
            $server[$key === 'CONTENT_TYPE' ? $key : 'HTTP_' . $key] = $value;
        }

        if ($this->user !== null) {
            $auth = $app->make(AuthManager::class);
            $this->assertInstanceOf(AuthManager::class, $auth);
            $auth->guard()->setUser($this->user);
        }

        $response = $kernel->handle(Request::create($uri, $method, $data, $this->cookies, $files, $server, $body));
        $session = $app->has(Session::class) ? $app->make(Session::class) : null;
        $this->errors = $session instanceof Session ? $session->getErrors() : [];

        foreach ($response->getHeader('Set-Cookie') as $header) {
            [$pair] = explode(';', $header);
            [$name, $value] = explode('=', $pair, 2);
            $this->cookies[$name] = $value;
        }

        if (preg_match('/name="_token" value="([^"]+)"/', (string) $response->getBody(), $match) === 1) {
            $this->token = $match[1];
        }

        return $response;
    }
}
