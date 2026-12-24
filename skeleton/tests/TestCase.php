<?php

namespace Tests;

use Exora\Core\Application;
use Exora\Database\DatabaseManager;
use Exora\Database\Migrations\Migrator;
use Exora\Http\Request;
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

        foreach (array_keys($this->environment()) as $key) {
            unset($_ENV[$key]);
            putenv($key);
        }

        gc_collect_cycles();
        @unlink($this->database);
    }

    protected function get(string $uri): ResponseInterface
    {
        return $this->send('GET', $uri);
    }

    /**
     * Submit a form with the CSRF token of the last page opened.
     *
     * @param array<string, string> $data
     */
    protected function post(string $uri, array $data = []): ResponseInterface
    {
        return $this->send('POST', $uri, $data + ['_token' => $this->token]);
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
     * @param array<string, string> $data
     */
    private function send(string $method, string $uri, array $data = []): ResponseInterface
    {
        $kernel = (require dirname(__DIR__) . '/bootstrap/http.php')($this->app());
        $response = $kernel->handle(Request::create($uri, $method, $data, $this->cookies));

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
