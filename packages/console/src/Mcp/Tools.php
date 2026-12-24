<?php

declare(strict_types=1);

namespace Exora\Console\Mcp;

use Exora\Core\Application;
use Exora\Core\Config\Repository;
use Exora\Core\Env\Dotenv;
use Exora\Database\Connection;
use Exora\Database\DatabaseManager;
use Exora\Http\Router\Router;

/**
 * What an assistant may look at. Every tool only reads.
 */
class Tools
{
    private readonly Redactor $redactor;

    public function __construct(private readonly Application $app)
    {
        $file = $app->environmentPath();
        $this->redactor = new Redactor(is_file($file) ? Dotenv::parse((string) file_get_contents($file)) : []);
    }

    /**
     * @return list<array<string, mixed>> as tools/list wants them
     */
    public static function definitions(): array
    {
        $tool = static fn (string $name, string $description, array $properties = []): array => [
            'name' => $name,
            'description' => $description,
            'inputSchema' => ['type' => 'object', 'additionalProperties' => false]
                + ($properties === [] ? [] : ['properties' => $properties]),
            'annotations' => ['readOnlyHint' => true, 'openWorldHint' => false],
        ];

        return [
            $tool('list_routes', 'Every route of the application: method, URI, name, controller action, middleware.'),
            $tool('database_schema', 'Tables of the configured database and their columns. Never any rows.', [
                'table' => ['type' => 'string', 'description' => 'Only this table.'],
            ]),
            $tool('config', 'The configuration in effect, with secrets hidden.', [
                'file' => ['type' => 'string', 'description' => 'Only config/{file}.php, for example "database".'],
            ]),
            $tool('recent_errors', 'The latest errors in storage/logs, newest first. Secrets and e-mail addresses are hidden.', [
                'limit' => ['type' => 'integer', 'description' => 'How many, at most 50 (default 10).'],
            ]),
        ];
    }

    /**
     * @param array<mixed> $arguments
     */
    public function call(string $name, array $arguments): string
    {
        $result = match ($name) {
            'list_routes' => $this->routes(),
            'database_schema' => $this->schema(is_string($arguments['table'] ?? null) ? $arguments['table'] : ''),
            'config' => $this->config(is_string($arguments['file'] ?? null) ? $arguments['file'] : ''),
            'recent_errors' => $this->errors(is_numeric($arguments['limit'] ?? null) ? (int) $arguments['limit'] : 10),
            default => throw new \InvalidArgumentException("Unknown tool: {$name}"),
        };

        return (string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function redactor(): Redactor
    {
        return $this->redactor;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function routes(): array
    {
        $router = $this->app->make(Router::class);

        if (!$router instanceof Router) {
            throw new \RuntimeException('No routes are loaded.');
        }

        // HEAD only repeats GET.
        return array_values(array_filter($router->getRoutes()->toArray(), static fn (array $route): bool => $route['method'] !== 'HEAD'));
    }

    /**
     * @return array<string, mixed>
     */
    private function schema(string $only): array
    {
        $manager = $this->app->make(DatabaseManager::class);

        if (!$manager instanceof DatabaseManager) {
            throw new \RuntimeException('There is no database.');
        }

        $connection = $manager->connection();
        $driver = (string) $connection->pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $tables = [];

        foreach ($this->columns($connection, $driver) as $row) {
            $row = array_change_key_case((array) $row);
            $table = (string) $row['table_name'];

            if ($only === '' || $table === $only) {
                $tables[$table][] = [
                    'column' => (string) $row['column_name'],
                    'type' => (string) $row['data_type'],
                    'nullable' => in_array($row['is_nullable'], ['YES', 1, '1'], true),
                ];
            }
        }

        if ($only !== '' && $tables === []) {
            throw new \RuntimeException("There is no table [{$only}].");
        }

        return ['driver' => $driver, 'tables' => $tables];
    }

    /**
     * @return array<mixed>
     */
    private function columns(Connection $connection, string $driver): array
    {
        if ($driver === 'sqlite') {
            return $connection->select(
                'select m.name as table_name, p.name as column_name, p.type as data_type, case when p."notnull" = 0 and p.pk = 0 then 1 else 0 end as is_nullable '
                . "from sqlite_master m join pragma_table_info(m.name) p where m.type = 'table' and m.name not like 'sqlite_%' order by m.name, p.cid",
            );
        }

        $schema = $driver === 'mysql' ? 'database()' : 'current_schema()';

        return $connection->select(
            'select table_name, column_name, data_type, is_nullable from information_schema.columns '
            . "where table_schema = {$schema} order by table_name, ordinal_position",
        );
    }

    /**
     * @return array<mixed>
     */
    private function config(string $file): array
    {
        $config = $this->app->make('config');

        if (!$config instanceof Repository) {
            throw new \RuntimeException('There is no configuration.');
        }

        $all = $this->redactor->config($config->all());

        if ($file === '') {
            return $all;
        }

        if (!array_key_exists($file, $all)) {
            throw new \RuntimeException("There is no config/{$file}.php.");
        }

        return [$file => $all[$file]];
    }

    /**
     * @return list<string>
     */
    private function errors(int $limit): array
    {
        $limit = max(1, min($limit, 50));
        $files = glob($this->app->basePath('storage/logs') . '/*.log') ?: [];
        usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));
        $found = [];

        foreach ($files as $file) {
            // The end of a large file is enough.
            $text = (string) file_get_contents($file, false, null, max(0, (int) filesize($file) - 512 * 1024));
            $entries = preg_split('/^(?=\[\d{4}-\d\d-\d\d )/m', $text) ?: [];

            foreach (array_reverse($entries) as $entry) {
                if (preg_match('/^\[[^\]]+\] (?:\S+\.)?(?:ERROR|CRITICAL|ALERT|EMERGENCY):/', $entry) === 1) {
                    $found[] = $this->redactor->text($this->shorten($entry));

                    if (count($found) === $limit) {
                        return $found;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * The message and the top of the trace, without the values that were passed
     * along: those can be passwords.
     */
    private function shorten(string $entry): string
    {
        $lines = [];
        $frames = 0;

        foreach (preg_split('/\r?\n/', rtrim($entry)) ?: [] as $line) {
            if (preg_match('/^#\d+ /', $line) === 1) {
                if (++$frames > 8) {
                    continue;
                }

                $line = (string) preg_replace('/^(#\d+ .*?(?:\): |\]: )[^(]+)\(.*\)$/', '$1()', $line);
            }

            $lines[] = mb_strimwidth($line, 0, 500, '…');
        }

        return implode("\n", array_slice($lines, 0, 30));
    }
}
