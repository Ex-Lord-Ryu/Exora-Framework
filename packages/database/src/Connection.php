<?php

declare(strict_types=1);

namespace Exora\Database;

use Exora\Core\Support\Arr;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;

class Connection
{
    protected ?PDO $pdo = null;

    protected int $transactions = 0;

    /** @var list<array{int, \Closure}> the transaction depth with what waits for it */
    private array $afterCommit = [];

    /** @var list<array{sql: string, bindings: array<int, mixed>, time: float}> */
    protected array $queryLog = [];

    protected bool $loggingQueries = false;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(protected array $config, protected string $name = 'default')
    {
    }

    /**
     * @param array<string, mixed> $config
     */
    public function setConfig(array $config): void
    {
        $this->config = $config;
        $this->pdo = null;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDriverName(): string
    {
        $driver = strtolower((string) ($this->config['driver'] ?? 'sqlite'));

        return match ($driver) {
            'mariadb' => 'mysql',
            'postgres', 'postgresql' => 'pgsql',
            default => $driver,
        };
    }

    public function getConfig(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->config, $key, $default);
    }

    public function getTablePrefix(): string
    {
        return (string) ($this->config['prefix'] ?? '');
    }

    public function pdo(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        $driver = $this->getDriverName();
        $dsn = $this->buildDsn($driver);

        $options = array_replace([
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_EMULATE_PREPARES => false,
        ], (array) ($this->config['options'] ?? []));

        try {
            $this->pdo = new PDO($dsn, $this->config['username'] ?? null, $this->config['password'] ?? null, $options);
        } catch (PDOException $e) {
            $hint = DatabaseHint::for($e->getMessage(), $driver);

            throw new DatabaseException(
                "Could not connect to database [{$this->name}] using driver [{$driver}]: {$e->getMessage()}"
                    . ($hint !== null ? "\n{$hint}" : ''),
                0,
                $e,
            );
        }

        if ($driver === 'sqlite') {
            $this->pdo->exec('PRAGMA foreign_keys = ON');
        }

        return $this->pdo;
    }

    protected function buildDsn(string $driver): string
    {
        if ($driver === 'sqlite') {
            $database = (string) ($this->config['database'] ?? ':memory:');

            return 'sqlite:' . $database;
        }

        if ($driver === 'mysql') {
            $parts = [
                'host=' . ($this->config['host'] ?? '127.0.0.1'),
                'port=' . ($this->config['port'] ?? 3306),
                'dbname=' . ($this->config['database'] ?? ''),
            ];

            if (!empty($this->config['charset'])) {
                $parts[] = 'charset=' . $this->config['charset'];
            }

            if (!empty($this->config['unix_socket'])) {
                array_unshift($parts, 'unix_socket=' . $this->config['unix_socket']);
            }

            return 'mysql:' . implode(';', $parts);
        }

        if ($driver === 'pgsql') {
            $parts = [
                'host=' . ($this->config['host'] ?? '127.0.0.1'),
                'port=' . ($this->config['port'] ?? 5432),
                'dbname=' . ($this->config['database'] ?? ''),
            ];

            if (!empty($this->config['sslmode'])) {
                $parts[] = 'sslmode=' . $this->config['sslmode'];
            }

            return 'pgsql:' . implode(';', $parts);
        }

        throw new DatabaseException("Unsupported database driver [{$driver}].");
    }

    /**
     * Run a SELECT statement.
     *
     * @param array<int, mixed> $bindings
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $bindings = []): array
    {
        $statement = $this->run($sql, $bindings);

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * @param array<int, mixed> $bindings
     */
    public function cursor(string $sql, array $bindings = []): \Generator
    {
        $statement = $this->run($sql, $bindings);

        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            /** @var array<string, mixed> $row */
            yield $row;
        }
    }

    /**
     * Run a SELECT and return the first row.
     *
     * @param array<int, mixed> $bindings
     * @return array<string, mixed>|null
     */
    public function selectOne(string $sql, array $bindings = []): ?array
    {
        $rows = $this->select($sql, $bindings);

        return $rows[0] ?? null;
    }

    /**
     * Run a statement that modifies data and return affected row count.
     *
     * @param array<int, mixed> $bindings
     */
    public function affectingStatement(string $sql, array $bindings = []): int
    {
        if (self::$pretended !== null) {
            self::$pretended[] = $this->withValues($sql, $bindings);

            return 0;
        }

        return $this->run($sql, $bindings)->rowCount();
    }

    /**
     * Execute an unprepared SQL statement (DDL, pragma, etc.).
     */
    public function statement(string $sql): bool
    {
        if (self::$pretended !== null) {
            self::$pretended[] = $sql;

            return true;
        }

        $this->logQuery($sql, []);

        try {
            return $this->pdo()->exec($sql) !== false;
        } catch (PDOException $e) {
            if ($this->transactions === 0 && $this->isLostConnection($e)) {
                $this->pdo = null;
            }

            throw $e;
        }
    }

    /**
     * @param array<int, mixed> $bindings
     */
    public function insert(string $sql, array $bindings = []): bool
    {
        return $this->affectingStatement($sql, $bindings) > 0;
    }

    /**
     * @param array<int, mixed> $bindings
     * @param string|null $sequence the generated key column (PostgreSQL only; default "id")
     */
    public function insertGetId(string $sql, array $bindings = [], ?string $sequence = null): int
    {
        if (self::$pretended !== null) {
            self::$pretended[] = $this->withValues($sql, $bindings);

            return 0;
        }

        // PostgreSQL's lastInsertId() fails for tables without a sequence, so
        // ask the insert itself for the new row.
        if ($this->getDriverName() === 'pgsql') {
            $row = $this->run($sql . ' returning *', $bindings)->fetch(PDO::FETCH_ASSOC);
            $id = is_array($row) ? ($row[$sequence ?? 'id'] ?? 0) : 0;

            return is_numeric($id) ? (int) $id : 0;
        }

        $this->run($sql, $bindings);

        $id = $this->pdo()->lastInsertId($sequence);

        return (int) $id;
    }

    public function lastInsertId(): int
    {
        return (int) $this->pdo()->lastInsertId();
    }

    /** @var list<string>|null statements held back while pretending */
    private static ?array $pretended = null;

    /**
     * Collect what would change the database, on every connection, without
     * running it. Reading still happens. Calls on getPdo() are not held back.
     *
     * @param callable(): void $callback
     *
     * @return list<string>
     */
    public static function pretend(callable $callback): array
    {
        self::$pretended = [];

        try {
            $callback();

            return self::$pretended;
        } finally {
            self::$pretended = null;
        }
    }

    /**
     * For reading only: never run the result.
     *
     * @param array<int, mixed> $bindings
     */
    private function withValues(string $sql, array $bindings): string
    {
        foreach ($bindings as $value) {
            $text = $value === null ? 'null' : "'" . str_replace("'", "''", (string) (is_scalar($value) ? $value : get_debug_type($value))) . "'";
            $sql = (string) preg_replace('/\?/', addcslashes($text, '\\$'), $sql, 1);
        }

        return $sql;
    }

    public function getPdo(): PDO
    {
        return $this->pdo();
    }

    public function getQueryGrammar(): Query\Grammar
    {
        return match ($this->getDriverName()) {
            'mysql' => new Query\MySqlGrammar(),
            'pgsql' => new Query\PostgresGrammar(),
            default => new Query\SqliteGrammar(),
        };
    }

    public function getSchemaGrammar(): Schema\Grammars\Grammar
    {
        return match ($this->getDriverName()) {
            'mysql' => new Schema\Grammars\MySqlGrammar(),
            'pgsql' => new Schema\Grammars\PostgresGrammar(),
            default => new Schema\Grammars\SqliteGrammar(),
        };
    }

    public function getSchemaBuilder(): Schema\Builder
    {
        return new Schema\Builder($this);
    }

    public function table(string $table): Query\Builder
    {
        return new Query\Builder($this, null, $table);
    }

    public function query(): Query\Builder
    {
        return new Query\Builder($this);
    }

    // ---------------------------------------------------------------------
    // Transactions
    // ---------------------------------------------------------------------

    /**
     * Execute a callback inside a database transaction.
     *
     * With $attempts above 1 the whole callback runs again after a deadlock, so
     * it must not do anything outside the database. Only the outermost
     * transaction repeats: a deadlock ends all of it.
     *
     * @template T
     * @param callable(self): T $callback
     * @return T
     */
    public function transaction(callable $callback, int $attempts = 1): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            $outermost = $this->transactions === 0;
            $this->beginTransaction();

            try {
                $result = $callback($this);
                $this->commit();

                return $result;
            } catch (Throwable $e) {
                $this->rollBack();

                if (!$outermost || $attempt >= $attempts || !$this->isDeadlock($e)) {
                    throw $e;
                }

                usleep(random_int(10, 50) * 1000 * $attempt);
            }
        }
    }

    private function isDeadlock(Throwable $e): bool
    {
        for (; $e !== null; $e = $e->getPrevious()) {
            if ($e instanceof \PDOException && (in_array((string) $e->getCode(), ['40001', '40P01'], true)
                || str_contains($e->getMessage(), 'database is locked'))) {
                return true;
            }
        }

        return false;
    }

    public function beginTransaction(): void
    {
        if ($this->transactions === 0) {
            $this->reconnecting(fn (): bool => $this->pdo()->beginTransaction());
        } else {
            $this->pdo()->exec('SAVEPOINT trans' . ($this->transactions + 1));
        }

        $this->transactions++;
    }

    public function commit(): void
    {
        if ($this->transactions <= 0) {
            return;
        }

        // Counted down only once it worked: after a failed commit the
        // transaction is still open and rollBack() must see it.
        if ($this->transactions === 1) {
            // PostgreSQL answers COMMIT on a failed transaction with a silent
            // rollback; any statement before it reports the failure instead.
            if ($this->getDriverName() === 'pgsql') {
                $this->pdo()->exec('SELECT 1');
            }

            $this->pdo()->commit();
        } else {
            $this->pdo()->exec('RELEASE SAVEPOINT trans' . $this->transactions);
        }

        $this->transactions--;
        $this->settle();
    }

    /**
     * Run this once the outermost transaction has committed, or right away when
     * there is none. It is forgotten if the transaction around it rolls back.
     */
    public function afterCommit(\Closure $callback): void
    {
        if ($this->transactions === 0) {
            $callback();

            return;
        }

        $this->afterCommit[] = [$this->transactions, $callback];
    }

    /**
     * After a commit: what waited for a savepoint now waits for the level
     * around it, and runs when there is none left.
     */
    private function settle(): void
    {
        foreach ($this->afterCommit as &$waiting) {
            $waiting[0] = min($waiting[0], $this->transactions);
        }

        unset($waiting);

        if ($this->transactions > 0) {
            return;
        }

        [$ready, $this->afterCommit] = [$this->afterCommit, []];

        foreach ($ready as [, $callback]) {
            $callback();
        }
    }

    private function forget(int $level): void
    {
        $this->afterCommit = array_values(array_filter(
            $this->afterCommit,
            static fn (array $waiting): bool => $waiting[0] < $level,
        ));
    }

    public function rollBack(): void
    {
        if ($this->transactions <= 0) {
            return;
        }

        $this->forget($this->transactions);

        if ($this->transactions === 1) {
            $this->transactions = 0;

            try {
                if ($this->pdo()->inTransaction()) {
                    $this->pdo()->rollBack();
                }
            } catch (PDOException $e) {
                // The server drops the transaction with the connection; the
                // error that broke it is the one worth reporting.
                if (!$this->isLostConnection($e)) {
                    throw $e;
                }

                $this->pdo = null;
            }

            return;
        }

        try {
            $this->pdo()->exec('ROLLBACK TO SAVEPOINT trans' . $this->transactions);
        } catch (\PDOException) {
            // A deadlock already ended the whole transaction; keep the first error.
        }

        $this->transactions--;
    }

    public function transactionLevel(): int
    {
        return $this->transactions;
    }

    // ---------------------------------------------------------------------
    // Query log (debugging)
    // ---------------------------------------------------------------------

    public function enableQueryLog(): void
    {
        $this->loggingQueries = true;
    }

    public function disableQueryLog(): void
    {
        $this->loggingQueries = false;
    }

    /**
     * @return list<array{sql: string, bindings: array<int, mixed>, time: float}>
     */
    public function getQueryLog(): array
    {
        return $this->queryLog;
    }

    public function flushQueryLog(): void
    {
        $this->queryLog = [];
    }

    /**
     * @param array<int, mixed> $bindings
     */
    protected function run(string $sql, array $bindings, bool $retry = true): PDOStatement
    {
        $start = microtime(true);
        // MySQL prepares on the server, so nothing has run if this fails.
        $statement = $this->reconnecting(fn () => $this->pdo()->prepare($sql));

        foreach (array_values($bindings) as $index => $value) {
            $statement->bindValue($index + 1, $this->prepareBinding($value), $this->bindingType($value));
        }

        try {
            $statement->execute();
        } catch (\PDOException $e) {
            if ($this->transactions === 0 && $this->isLostConnection($e)) {
                // A write may or may not have reached the server, so only
                // reading is repeated; the next statement gets a new link.
                $this->pdo = null;

                if ($retry && preg_match('/^\s*select\b/i', $sql) === 1) {
                    return $this->run($sql, $bindings, false);
                }
            }

            throw UniqueConstraintViolationException::from($e) ?? $e;
        }

        $this->logQuery($sql, $bindings, microtime(true) - $start);

        return $statement;
    }

    /**
     * Send something that changes no data, once more on a new connection when
     * the server had closed the old one.
     *
     * @template T
     * @param callable(): T $send
     * @return T
     */
    private function reconnecting(callable $send): mixed
    {
        try {
            return $send();
        } catch (PDOException $e) {
            if ($this->transactions > 0 || !$this->isLostConnection($e)) {
                throw $e;
            }

            $this->pdo = null;

            return $send();
        }
    }

    private function isLostConnection(PDOException $e): bool
    {
        return preg_match(
            '/server has gone away|Lost connection|disconnected by the server|server closed the connection'
                . '|no connection to the server|terminating connection/i',
            $e->getMessage(),
        ) === 1;
    }

    protected function prepareBinding(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        return $value;
    }

    protected function bindingType(mixed $value): int
    {
        if ($value instanceof \DateTimeInterface || $value instanceof \BackedEnum || is_bool($value)) {
            return PDO::PARAM_STR;
        }

        return match (true) {
            is_int($value) => PDO::PARAM_INT,
            $value === null => PDO::PARAM_NULL,
            is_resource($value) => PDO::PARAM_LOB,
            default => PDO::PARAM_STR,
        };
    }

    /**
     * @param array<int, mixed> $bindings
     */
    protected function logQuery(string $sql, array $bindings, float $time = 0.0): void
    {
        if (!$this->loggingQueries) {
            return;
        }

        $this->queryLog[] = ['sql' => $sql, 'bindings' => $bindings, 'time' => $time];
    }

    public function disconnect(): void
    {
        $this->pdo = null;
        $this->transactions = 0;
        $this->afterCommit = [];
    }

    public function __destruct()
    {
        if ($this->transactions > 0) {
            try {
                $this->pdo?->rollBack();
            } catch (PDOException) {
                // Ignore errors during shutdown.
            }
        }
    }
}
