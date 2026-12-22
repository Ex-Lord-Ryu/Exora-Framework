<?php

declare(strict_types=1);

namespace Exora\Database\Schema;

use Closure;
use Exora\Database\Connection;

class Builder
{
    public function __construct(protected Connection $connection)
    {
    }

    /**
     * @param Closure(Blueprint): void $callback
     */
    public function create(string $table, Closure $callback): void
    {
        $blueprint = $this->createBlueprint($table, $callback);

        foreach ($this->grammar()->compileCreate($blueprint) as $sql) {
            $this->connection->statement($sql);
        }
    }

    /**
     * @param Closure(Blueprint): void $callback
     */
    public function createIfNotExists(string $table, Closure $callback): void
    {
        if (!$this->hasTable($table)) {
            $this->create($table, $callback);
        }
    }

    /**
     * Alter an existing table.
     *
     * @param Closure(Blueprint): void $callback
     */
    public function table(string $table, Closure $callback): void
    {
        $blueprint = new Blueprint($table, 'alter');
        $callback($blueprint);

        foreach ($this->grammar()->compileAdd($blueprint) as $sql) {
            $this->connection->statement($sql);
        }
    }

    public function drop(string $table): void
    {
        $this->connection->statement($this->grammar()->compileDrop($table));
    }

    public function dropIfExists(string $table): void
    {
        $this->connection->statement($this->grammar()->compileDropIfExists($table));
    }

    public function rename(string $from, string $to): void
    {
        $this->connection->statement($this->grammar()->compileRenameTable($from, $to));
    }

    public function hasTable(string $table): bool
    {
        return $this->connection->selectOne($this->grammar()->compileHasTableQuery(), [$table]) !== null;
    }

    public function hasColumn(string $table, string $column): bool
    {
        return in_array($column, $this->getColumnListing($table), true);
    }

    /**
     * @return list<string>
     */
    public function getColumnListing(string $table): array
    {
        $rows = $this->connection->select($this->grammar()->compileColumnListingQuery(), [$table]);

        return array_values(array_map(static fn (array $row): string => (string) array_values($row)[0], $rows));
    }

    public function getConnection(): Connection
    {
        return $this->connection;
    }

    public function getGrammar(): Grammars\Grammar
    {
        return $this->grammar();
    }

    protected function grammar(): Grammars\Grammar
    {
        return $this->connection->getSchemaGrammar();
    }

    /**
     * @param Closure(Blueprint): void $callback
     */
    protected function createBlueprint(string $table, Closure $callback): Blueprint
    {
        $blueprint = new Blueprint($table, 'create');
        $callback($blueprint);

        return $blueprint;
    }
}
