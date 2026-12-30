<?php

declare(strict_types=1);

namespace Exora\Database\Migrations;

use Exora\Core\Support\Str;
use Exora\Database\Connection;
use Exora\Database\Schema\Blueprint;

class Migrator
{
    public function __construct(
        protected Connection $connection,
        protected string $path,
        protected string $table = 'migrations',
        protected int $lockSeconds = 60,
    ) {
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getRepositoryName(): string
    {
        return $this->table;
    }

    public function ensureRepository(): void
    {
        $schema = $this->connection->getSchemaBuilder();

        if ($schema->hasTable($this->table)) {
            return;
        }

        $table = $this->table;

        $schema->create($table, function (Blueprint $blueprint): void {
            $blueprint->increments('id');
            $blueprint->string('migration');
            $blueprint->integer('batch');
            $blueprint->unique('migration');
        });
    }

    /**
     * @return list<string> migration names (file basenames without .php), sorted
     */
    public function getMigrationFiles(): array
    {
        if (!is_dir($this->path)) {
            return [];
        }

        $files = glob(rtrim($this->path, '/\\') . DIRECTORY_SEPARATOR . '*.php') ?: [];
        $names = array_map(static fn (string $file): string => pathinfo($file, PATHINFO_FILENAME), $files);
        sort($names);

        return $names;
    }

    /**
     * @return list<array{migration: string, batch: int}>
     */
    public function getRan(): array
    {
        $this->ensureRepository();

        $rows = $this->connection->select('select migration, batch from ' . $this->connection->getQueryGrammar()->wrap($this->table) . ' order by batch asc, id asc');
        $ran = [];

        foreach ($rows as $row) {
            $ran[] = ['migration' => (string) $row['migration'], 'batch' => (int) $row['batch']];
        }

        return $ran;
    }

    /**
     * @return list<string>
     */
    public function pendingMigrations(): array
    {
        $ran = array_map(static fn (array $row): string => $row['migration'], $this->getRan());

        return array_values(array_filter(
            $this->getMigrationFiles(),
            static fn (string $name): bool => !in_array($name, $ran, true),
        ));
    }

    /**
     * The statements run() would send, by migration, without sending them.
     *
     * @return array<string, list<string>>
     */
    public function pretend(): array
    {
        // Not through pendingMigrations(): that creates the migrations table.
        $ran = $this->connection->getSchemaBuilder()->hasTable($this->table)
            ? array_column($this->getRan(), 'migration')
            : [];
        $statements = [];

        foreach (array_diff($this->getMigrationFiles(), $ran) as $name) {
            $migration = $this->resolve($name);
            $statements[$name] = Connection::pretend(static fn () => $migration->up());
        }

        return $statements;
    }

    /**
     * Run all pending migrations. Returns the names that ran.
     *
     * @param (callable(string, float): void)|null $each told each name and its seconds, as it finishes
     *
     * @return list<string>
     */
    public function run(?callable $each = null): array
    {
        return $this->locked(fn (): array => $this->runPending($each));
    }

    /**
     * @param (callable(string, float): void)|null $each
     *
     * @return list<string>
     */
    private function runPending(?callable $each): array
    {
        $this->ensureRepository();

        $pending = $this->pendingMigrations();

        if ($pending === []) {
            return [];
        }

        $batch = $this->getLastBatch() + 1;
        $ran = [];

        foreach ($pending as $name) {
            $started = microtime(true);
            $migration = $this->resolve($name);
            $apply = function () use ($migration, $name, $batch): void {
                $migration->up();

                $this->connection->table($this->table)->insert([
                    'migration' => $name,
                    'batch' => $batch,
                ]);
            };

            $this->atomically($apply);

            $ran[] = $name;

            if ($each !== null) {
                $each($name, microtime(true) - $started);
            }
        }

        return $ran;
    }

    /**
     * One migrate or rollback at a time, so two servers deploying together do
     * not run the same migration twice. SQLite needs no help: it is one file on
     * one server, and its transaction rejects the second run.
     *
     * @param \Closure(): list<string> $work
     *
     * @return list<string>
     */
    private function locked(\Closure $work): array
    {
        $driver = $this->connection->getDriverName();

        if (!in_array($driver, ['mysql', 'pgsql'], true)) {
            return $work();
        }

        // MySQL lock names are shared by every database of the server.
        $name = 'exora_migrate_' . md5($this->connection->getConfig('database') . '.' . $this->connection->getTablePrefix() . $this->table);
        $deadline = microtime(true) + $this->lockSeconds;

        while (!$this->tryLock($driver, $name)) {
            if (microtime(true) >= $deadline) {
                throw new MigrationException('Another migration is still running on this database.');
            }

            usleep(200_000);
        }

        try {
            return $work();
        } finally {
            $this->connection->select($driver === 'mysql' ? 'select release_lock(?)' : 'select pg_advisory_unlock(hashtext(?))', [$name]);
        }
    }

    private function tryLock(string $driver, string $name): bool
    {
        $row = $this->connection->selectOne(
            $driver === 'mysql' ? 'select get_lock(?, 0) as locked' : 'select pg_try_advisory_lock(hashtext(?)) as locked',
            [$name],
        );

        return (bool) ($row['locked'] ?? false);
    }

    /**
     * All or nothing where the database can undo a schema change. MySQL
     * commits each one by itself.
     */
    private function atomically(\Closure $change): void
    {
        if (in_array($this->connection->getDriverName(), ['sqlite', 'pgsql'], true)) {
            $this->connection->transaction($change);
        } else {
            $change();
        }
    }

    /**
     * Roll back the last batch, or the given number of migrations.
     *
     * @param (callable(string, float): void)|null $each told each name and its seconds, as it finishes
     *
     * @return list<string> names that were rolled back
     */
    public function rollback(?int $steps = null, ?callable $each = null): array
    {
        return $this->locked(fn (): array => $this->undo($steps, $each));
    }

    /**
     * @param (callable(string, float): void)|null $each
     *
     * @return list<string>
     */
    private function undo(?int $steps, ?callable $each): array
    {
        $ran = $this->getRan();

        if ($ran === []) {
            return [];
        }

        if ($steps === null) {
            $lastBatch = (int) end($ran)['batch'];
            $toRollback = array_values(array_filter($ran, static fn (array $row): bool => $row['batch'] === $lastBatch));
        } else {
            $toRollback = array_slice($ran, -max(1, $steps));
        }

        $toRollback = array_reverse($toRollback);
        $rolledBack = [];

        foreach ($toRollback as $row) {
            $name = $row['migration'];
            $started = microtime(true);
            $migration = $this->resolve($name);
            $this->atomically(function () use ($migration, $name): void {
                $migration->down();

                $this->connection->table($this->table)->where('migration', '=', $name)->delete();
            });
            $rolledBack[] = $name;

            if ($each !== null) {
                $each($name, microtime(true) - $started);
            }
        }

        return $rolledBack;
    }

    /**
     * Roll back every ran migration.
     *
     * @return list<string>
     */
    public function reset(): array
    {
        $ran = $this->getRan();

        if ($ran === []) {
            return [];
        }

        return $this->rollback(count($ran));
    }

    /**
     * @return list<array{migration: string, batch: ?int, ran: bool}>
     */
    public function status(): array
    {
        $ran = [];

        foreach ($this->getRan() as $row) {
            $ran[$row['migration']] = $row['batch'];
        }

        $status = [];

        foreach ($this->getMigrationFiles() as $name) {
            $status[] = [
                'migration' => $name,
                'batch' => $ran[$name] ?? null,
                'ran' => array_key_exists($name, $ran),
            ];
        }

        return $status;
    }

    public function getLastBatch(): int
    {
        $ran = $this->getRan();
        $last = end($ran);

        return $last === false ? 0 : (int) $last['batch'];
    }

    /**
     * Instantiate the Migration defined by a migration file. Files may return an
     * anonymous Migration instance, or define a class named after the file
     * (timestamp prefix stripped, StudlyCase).
     */
    public function resolve(string $name): Migration
    {
        $file = rtrim($this->path, '/\\') . DIRECTORY_SEPARATOR . $name . '.php';

        if (!is_file($file)) {
            throw new MigrationException("Migration file [{$file}] does not exist.");
        }

        $result = require $file;

        if ($result instanceof Migration) {
            return $result;
        }

        $class = $this->classFromName($name);

        if (class_exists($class)) {
            $instance = new $class();

            if ($instance instanceof Migration) {
                return $instance;
            }
        }

        throw new MigrationException(
            "Migration [{$name}] must return a Migration instance (anonymous class) or define class [{$class}] extending " . Migration::class . '.',
        );
    }

    public function classFromName(string $name): string
    {
        $withoutTimestamp = preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', $name) ?? $name;

        return Str::studly($withoutTimestamp);
    }
}
