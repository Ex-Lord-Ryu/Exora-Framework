<?php

declare(strict_types=1);

namespace Exora\Database;

/**
 * A copy of the database in one file. SQLite copies itself; MySQL and
 * PostgreSQL are dumped by their own mysqldump and pg_dump.
 */
class Backup
{
    /**
     * @param string|null $binary the dump program, when it is not on PATH
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ?string $binary = null,
    ) {
    }

    public function extension(): string
    {
        return $this->connection->getDriverName() === 'sqlite' ? 'sqlite' : 'sql';
    }

    /**
     * Write the backup. A failed one leaves no file behind.
     */
    public function to(string $file): void
    {
        if (file_exists($file)) {
            throw new DatabaseException("The file already exists: {$file}");
        }

        if (!is_dir(dirname($file)) && !mkdir(dirname($file), 0700, true) && !is_dir(dirname($file))) {
            throw new DatabaseException('Cannot create the folder ' . dirname($file));
        }

        $partial = $file . '.part';

        try {
            match ($this->connection->getDriverName()) {
                'sqlite' => $this->sqlite($partial),
                'mysql' => $this->dump($this->mysqlCommand(), ['MYSQL_PWD' => $this->setting('password')], $partial),
                'pgsql' => $this->dump($this->pgsqlCommand(), ['PGPASSWORD' => $this->setting('password'), 'PGSSLMODE' => $this->setting('sslmode')], $partial),
                default => throw new DatabaseException('This database cannot be backed up.'),
            };

            // Only the owner: a backup holds everything.
            @chmod($partial, 0600);
            rename($partial, $file);
        } finally {
            if (is_file($partial)) {
                unlink($partial);
            }
        }
    }

    private function sqlite(string $file): void
    {
        // A consistent copy even while the application is writing.
        $this->connection->pdo()->exec('VACUUM INTO ' . $this->connection->pdo()->quote($file));
    }

    /**
     * The password travels in the environment, never on the command line.
     *
     * @return list<string>
     */
    private function mysqlCommand(): array
    {
        $socket = $this->setting('unix_socket');

        return [
            $this->program('mysqldump'),
            ...($socket !== '' ? ['--socket=' . $socket] : ['--host=' . $this->setting('host', '127.0.0.1'), '--port=' . $this->setting('port', '3306')]),
            '--user=' . $this->setting('username', 'root'),
            '--single-transaction',
            '--routines',
            '--triggers',
            '--hex-blob',
            '--no-tablespaces',
            '--default-character-set=utf8mb4',
            $this->setting('database'),
        ];
    }

    /**
     * @return list<string>
     */
    private function pgsqlCommand(): array
    {
        return [
            $this->program('pg_dump'),
            '--host=' . $this->setting('host', '127.0.0.1'),
            '--port=' . $this->setting('port', '5432'),
            '--username=' . $this->setting('username', 'postgres'),
            '--no-password',
            '--no-owner',
            '--format=plain',
            $this->setting('database'),
        ];
    }

    private function setting(string $key, string $default = ''): string
    {
        $value = (string) $this->connection->getConfig($key, '');

        return $value !== '' ? $value : $default;
    }

    private function program(string $name): string
    {
        if ($this->binary !== null && $this->binary !== '') {
            if (!is_file($this->binary)) {
                throw new DatabaseException("Not found: {$this->binary}");
            }

            return $this->binary;
        }

        $names = PHP_OS_FAMILY === 'Windows' ? [$name . '.exe'] : [$name];

        foreach (explode(PATH_SEPARATOR, (string) (getenv('PATH') ?: getenv('Path'))) as $directory) {
            foreach ($names as $candidate) {
                $path = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $candidate;

                if ($directory !== '' && is_file($path)) {
                    return $path;
                }
            }
        }

        throw new DatabaseException("{$name} was not found. Add its folder to PATH, or pass --binary=/full/path/to/{$name}.");
    }

    /**
     * @param list<string>          $command
     * @param array<string, string> $environment
     */
    private function dump(array $command, array $environment, string $file): void
    {
        $errors = tmpfile();

        if ($errors === false) {
            throw new DatabaseException('Cannot create a temporary file.');
        }

        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => ['file', $file, 'w'], 2 => $errors],
            $pipes,
            null,
            array_filter($environment, static fn (string $value): bool => $value !== '') + getenv(),
        );

        if (!is_resource($process)) {
            throw new DatabaseException("Could not start {$command[0]}.");
        }

        fclose($pipes[0]);
        $code = proc_close($process);
        rewind($errors);
        $message = trim((string) stream_get_contents($errors));
        fclose($errors);

        if ($code !== 0) {
            throw new DatabaseException("The dump failed: {$message}");
        }
    }
}
