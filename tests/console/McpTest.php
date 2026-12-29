<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use Exora\Console\Mcp\Redactor;
use Exora\Console\Mcp\Server;
use Exora\Console\Mcp\Tools;
use Exora\Console\Support\Vibe;
use Exora\Core\Application;
use Exora\Core\Config\Repository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class McpTest extends TestCase
{
    private const META = ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => []];

    private string $base = '';

    protected function tearDown(): void
    {
        Application::setInstance(null);

        if ($this->base !== '') {
            foreach ([...glob($this->base . '/storage/logs/*') ?: [], ...glob($this->base . '/{,.}*', GLOB_BRACE) ?: []] as $file) {
                is_file($file) && unlink($file);
            }

            @rmdir($this->base . '/storage/logs');
            @rmdir($this->base . '/storage');
            @rmdir($this->base);
        }
    }

    public function test_an_older_client_opens_with_initialize(): void
    {
        $init = $this->send('initialize', ['protocolVersion' => '2025-06-18']);
        $this->assertSame('2025-06-18', $init['result']['protocolVersion']);
        $this->assertSame('exora', $init['result']['serverInfo']['name']);
        $this->assertSame('2025-11-25', $this->send('initialize', ['protocolVersion' => '2099-01-01'])['result']['protocolVersion']);
        $this->assertNull($this->server()->handle('{"jsonrpc":"2.0","method":"notifications/initialized"}'));
        $this->assertSame([], $this->send('ping')['result']);

        $list = $this->send('tools/list')['result'];
        $this->assertSame(['list_routes', 'database_schema', 'config', 'recent_errors'], array_column($list['tools'], 'name'));
        $this->assertArrayNotHasKey('resultType', $list);
    }

    public function test_a_2026_client_needs_no_handshake(): void
    {
        $found = $this->send('server/discover', ['_meta' => self::META])['result'];
        $this->assertSame(['complete', ['2026-07-28'], 0, 'private'], [$found['resultType'], $found['supportedVersions'], $found['ttlMs'], $found['cacheScope']]);
        $this->assertSame('exora', $found['_meta']['io.modelcontextprotocol/serverInfo']['name']);

        $call = $this->send('tools/call', ['_meta' => self::META, 'name' => 'config', 'arguments' => ['file' => 'app']])['result'];
        $this->assertSame('complete', $call['resultType']);
        $this->assertSame([['type' => 'text', 'text' => 'config {"file":"app"}']], $call['content']);
        $this->assertFalse($call['isError']);
        $this->assertSame(-32601, $this->send('ping', ['_meta' => self::META])['error']['code']);
    }

    public function test_bad_messages_get_the_codes_of_the_protocol(): void
    {
        $this->assertSame(-32700, $this->server()->handle('not json')['error']['code'] ?? null);
        $this->assertSame(-32600, $this->server()->handle('{"id":1}')['error']['code'] ?? null);
        $this->assertSame(-32601, $this->send('resources/list')['error']['code']);
        $this->assertSame(-32602, $this->send('tools/call', ['name' => 'delete_everything'])['error']['code']);
        $this->assertSame(-32602, $this->send('tools/list', ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28']])['error']['code']);

        $old = $this->send('tools/list', ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '1900-01-01']])['error'];
        $this->assertSame(-32022, $old['code']);
        $this->assertSame('1900-01-01', $old['data']['requested']);
    }

    public function test_secrets_do_not_leave(): void
    {
        $redactor = new Redactor(['APP_KEY' => 'base64:QUJDREVGR0hJSktMTU5PUA==', 'DB_PASSWORD' => 'hunter22', 'APP_NAME' => 'Shop']);

        $text = $redactor->text('Shop hunter22 QUJDREVGR0hJSktMTU5PUA== budi@example.com mysql://root:pw@db/x '
            . str_repeat('a1', 20) . " Duplicate entry '0812' for key 'phone' Key (nik)=(3201) exists");
        $this->assertStringStartsWith('Shop (hidden) (hidden) (hidden) mysql://(hidden)@db/x (hidden) ', $text);
        $this->assertStringNotContainsString('0812', $text);
        $this->assertStringNotContainsString('3201', $text);

        $config = $redactor->config([
            'auth' => ['verify_email' => true, 'table' => 'users', 'passwords' => ['x' => 'y']],
            'services' => ['shop' => ['api_key' => 'abc', 'token' => 123, 'host' => 'api.test', 'secret' => null, 'headers' => ['X' => 'y']]],
        ]);
        $this->assertSame(['verify_email' => true, 'table' => 'users', 'passwords' => '(hidden)'], $config['auth']);
        $this->assertSame(['api_key' => '(hidden)', 'token' => '(hidden)', 'host' => '(hidden)', 'secret' => null, 'headers' => '(hidden)'], $config['services']['shop']);
    }

    public function test_logs_and_outside_services_give_nothing_away(): void
    {
        $redactor = new Redactor();
        $text = $redactor->text('login password=hunter2secret pin: 123456 nik=3174012345678901 phone 081234567890');

        foreach (['hunter2secret', '123456', '3174012345678901', '081234567890'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }

        $config = $redactor->config(['services' => ['pay' => ['pin' => '9911', 'sandi' => 'buka', 'merchant' => 'M-1', 'live' => true]]]);
        $this->assertSame(['pin' => '(hidden)', 'sandi' => '(hidden)', 'merchant' => '(hidden)', 'live' => true], $config['services']['pay']);
    }

    public function test_the_tools_read_the_project(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-mcp-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/storage/logs', 0777, true);
        file_put_contents($this->base . '/.env', "DB_PASSWORD=topsecretpw\n");
        file_put_contents($this->base . '/storage/logs/exora-2026-01-01.log', "[2026-01-01 10:00:00] exora.INFO: Mail with a link\n"
            . "[2026-01-01 10:00:01] exora.ERROR: Failed for budi@example.com with topsecretpw\nRuntimeException: boom in /app/x.php:3\n"
            . "#0 /app/y.php(9): App\\Auth->check('rahasia-ku')\n#1 {main}\n");

        $app = new Application($this->base);
        $app->instance('config', new Repository(['database' => ['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:']]]]));
        $app->registerProviders([\Exora\Database\DatabaseServiceProvider::class]);
        $app->bootstrap();
        $db = $app->make(\Exora\Database\DatabaseManager::class);
        $this->assertInstanceOf(\Exora\Database\DatabaseManager::class, $db);
        $db->connection()->statement('create table notes (id integer primary key, body text, seen integer not null)');
        $db->connection()->statement("insert into notes (body, seen) values ('a row that stays private', 1)");
        $tools = new Tools($app);

        $schema = $tools->call('database_schema', []);
        $this->assertStringContainsString('"column": "body"', $schema);
        $this->assertStringNotContainsString('stays private', $schema);
        $decoded = json_decode($schema, true);
        $this->assertSame([false, true, false], array_column($decoded['tables']['notes'], 'nullable'));

        $errors = (array) json_decode($tools->call('recent_errors', []), true);
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('boom in /app/x.php:3', $errors[0]);
        $this->assertStringContainsString('App\\Auth->check()', $errors[0]);

        foreach (['budi@example.com', 'topsecretpw', 'rahasia-ku', 'Mail with a link'] as $secret) {
            $this->assertStringNotContainsString($secret, $errors[0]);
        }

        $this->expectException(\RuntimeException::class);
        $tools->call('database_schema', ['table' => "notes' or 1=1"]);
    }

    #[DataProvider('servers')]
    public function test_the_schema_of_a_database_server(string $driver): void
    {
        $config = json_decode((string) getenv('EXORA_TEST_' . strtoupper($driver)), true);

        if (!is_array($config)) {
            $this->markTestSkipped("No {$driver} server to test against.");
        }

        $app = new Application(sys_get_temp_dir());
        $app->instance('config', new Repository(['database' => ['default' => $driver, 'connections' => [$driver => ['driver' => $driver] + $config]]]));
        $app->registerProviders([\Exora\Database\DatabaseServiceProvider::class]);
        $app->bootstrap();
        $db = $app->make(\Exora\Database\DatabaseManager::class);
        $this->assertInstanceOf(\Exora\Database\DatabaseManager::class, $db);
        $db->connection()->statement('drop table if exists mcp_notes');
        $db->connection()->statement('create table mcp_notes (id integer primary key, body text, seen integer not null)');

        try {
            $found = json_decode((new Tools($app))->call('database_schema', ['table' => 'mcp_notes']), true);
        } finally {
            $db->connection()->statement('drop table mcp_notes');
        }

        $columns = $found['tables']['mcp_notes'];
        $this->assertSame(['id', 'body', 'seen'], array_column($columns, 'column'));
        $this->assertSame([false, true, false], array_column($columns, 'nullable'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function servers(): array
    {
        return ['mysql' => ['mysql'], 'pgsql' => ['pgsql']];
    }

    public function test_the_entry_in_mcp_json_leaves_others_alone(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-mcp-' . bin2hex(random_bytes(6));
        mkdir($this->base);
        $vibe = new Vibe($this->base);
        $file = $this->base . '/.mcp.json';

        $this->assertTrue($vibe->mcp(true));
        $this->assertSame(['command' => 'php', 'args' => ['exora', 'vibe:mcp']], json_decode((string) file_get_contents($file), true)['mcpServers']['exora']);
        $vibe->mcp(false);
        $this->assertFileDoesNotExist($file);

        file_put_contents($file, '{"mcpServers":{"other":{"command":"x","env":{}}}}');
        $vibe->mcp(true);
        $vibe->mcp(false);
        $this->assertStringContainsString('"env": {}', (string) file_get_contents($file));
        $this->assertStringNotContainsString('exora', (string) file_get_contents($file));

        file_put_contents($file, '{broken');
        $this->assertFalse($vibe->mcp(true));
        $this->assertSame('{broken', file_get_contents($file));
    }

    private function server(): Server
    {
        return new Server(static fn (string $name, array $arguments): array => [$name . ' ' . json_encode($arguments), false], '1.4.0');
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function send(string $method, array $params = []): array
    {
        $reply = $this->server()->handle((string) json_encode(['jsonrpc' => '2.0', 'id' => 7, 'method' => $method, 'params' => $params]));
        $this->assertNotNull($reply);
        $this->assertSame(7, $reply['id']);

        return (array) json_decode((string) json_encode($reply), true);
    }
}
