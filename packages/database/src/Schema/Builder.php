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

        if ($this->connection->getDriverName() === 'sqlite') {
            $this->editSqlite($blueprint);
        }

        foreach ($this->grammar()->compileAdd($blueprint) as $sql) {
            $this->connection->statement($sql);
        }
    }

    /**
     * What SQLite has no statement for, taken out of the blueprint and done here.
     */
    private function editSqlite(Blueprint $blueprint): void
    {
        $editor = new SqliteTableEditor($this->connection, $blueprint->table);

        $drops = $columns = [];

        foreach ($blueprint->drops as $drop) {
            if ($drop['type'] === 'foreign') {
                $editor->dropForeign($drop['name']);
            } else {
                $drops[] = $drop;
            }
        }

        foreach ($blueprint->columns as $column) {
            if ($column->change) {
                $editor->changeColumn($column);
            } else {
                $columns[] = $column;
            }
        }

        // SQLite refuses to drop a column that an index still names.
        foreach ($this->getIndexes($blueprint->table) as $index) {
            if (
                array_diff($index['columns'], $blueprint->dropColumns) === []
                && !str_starts_with($index['name'], 'sqlite_autoindex')
                && !in_array($index['name'], array_column($drops, 'name'), true)
            ) {
                $drops[] = ['type' => 'index', 'name' => $index['name']];
            }
        }

        $blueprint->drops = $drops;
        $blueprint->columns = $columns;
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

    /**
     * The tables and views of this database (or schema, in PostgreSQL).
     *
     * @return list<array{name: string, type: 'table'|'view'}>
     */
    public function getTables(): array
    {
        $sql = match ($this->connection->getDriverName()) {
            'mysql' => 'select table_name as name, table_type as type from information_schema.tables where table_schema = database() order by table_name',
            'pgsql' => 'select table_name as name, table_type as type from information_schema.tables where table_schema = current_schema() order by table_name',
            // Virtual tables first: they take their own helper tables with them.
            default => "select name, type from sqlite_master where type in ('table', 'view') and name not like 'sqlite\\_%' escape '\\' order by sql like 'CREATE VIRTUAL%' desc, name",
        };

        return array_map(static fn (array $row): array => [
            'name' => (string) $row['name'],
            'type' => stripos((string) $row['type'], 'view') === false ? 'table' : 'view',
        ], array_values($this->connection->select($sql)));
    }

    /**
     * Remove every table and view, with their data.
     *
     * @return int how many were removed
     */
    public function dropAllTables(): int
    {
        $driver = $this->connection->getDriverName();
        $tables = $this->getTables();
        // Views first, so that nothing is left pointing at a dropped table.
        usort($tables, static fn (array $a, array $b): int => ($b['type'] === 'view') <=> ($a['type'] === 'view'));
        $quote = $driver === 'mysql' ? '`' : '"';

        $this->foreignKeyChecks(false);

        try {
            foreach ($tables as $table) {
                $name = $quote . str_replace($quote, $quote . $quote, $table['name']) . $quote;
                $this->connection->statement("drop {$table['type']} if exists {$name}" . ($driver === 'pgsql' ? ' cascade' : ''));
            }
        } finally {
            $this->foreignKeyChecks(true);
        }

        return count($tables);
    }

    private function foreignKeyChecks(bool $on): void
    {
        match ($this->connection->getDriverName()) {
            'mysql' => $this->connection->statement('set foreign_key_checks = ' . ($on ? '1' : '0')),
            'sqlite' => $this->connection->statement('pragma foreign_keys = ' . ($on ? 'on' : 'off')),
            default => true,
        };
    }

    /**
     * @return list<array{name: string, type: string, nullable: bool, default: ?string}>
     */
    public function getColumns(string $table): array
    {
        $sql = match ($this->connection->getDriverName()) {
            'mysql' => 'select column_name as name, column_type as type, is_nullable as nullable, column_default as def from information_schema.columns where table_schema = database() and table_name = ? order by ordinal_position',
            'pgsql' => "select column_name as name, data_type || coalesce('(' || character_maximum_length || ')', '') as type, is_nullable as nullable, column_default as def from information_schema.columns where table_schema = current_schema() and table_name = ? order by ordinal_position",
            default => 'select name, type, case when "notnull" = 1 or pk > 0 then \'NO\' else \'YES\' end as nullable, dflt_value as def from pragma_table_info(?)',
        };

        return array_values(array_map(static fn (array $row): array => [
            'name' => (string) $row['name'],
            'type' => strtolower((string) $row['type']),
            'nullable' => strtoupper((string) $row['nullable']) === 'YES',
            'default' => $row['def'] === null ? null : (string) $row['def'],
        ], $this->connection->select($sql, [$table])));
    }

    /**
     * @return list<array{name: string, columns: list<string>, unique: bool}>
     */
    public function getIndexes(string $table): array
    {
        $sql = match ($this->connection->getDriverName()) {
            'mysql' => 'select index_name as name, column_name as col, 1 - non_unique as uniq from information_schema.statistics where table_schema = database() and table_name = ? order by index_name, seq_in_index',
            'pgsql' => 'select i.relname as name, a.attname as col, ix.indisunique::int as uniq from pg_class t join pg_index ix on ix.indrelid = t.oid join pg_class i on i.oid = ix.indexrelid join pg_attribute a on a.attrelid = t.oid and a.attnum = any(ix.indkey) where t.relname = ? and t.relnamespace = current_schema()::regnamespace order by i.relname, array_position(ix.indkey::int[], a.attnum::int)',
            default => 'select l.name as name, i.name as col, l."unique" as uniq from pragma_index_list(?) as l, pragma_index_info(l.name) as i order by l.name, i.seqno',
        };
        $indexes = [];

        foreach ($this->connection->select($sql, [$table]) as $row) {
            $name = (string) $row['name'];
            $indexes[$name] ??= ['name' => $name, 'columns' => [], 'unique' => (int) $row['uniq'] === 1];
            $indexes[$name]['columns'][] = (string) $row['col'];
        }

        return array_values($indexes);
    }

    /**
     * @return list<array{column: string, on: string, references: string}>
     */
    public function getForeignKeys(string $table): array
    {
        $sql = match ($this->connection->getDriverName()) {
            'mysql' => 'select column_name as col, referenced_table_name as other, referenced_column_name as target from information_schema.key_column_usage where table_schema = database() and table_name = ? and referenced_table_name is not null order by column_name',
            'pgsql' => "select k.column_name as col, c.table_name as other, c.column_name as target from information_schema.table_constraints t join information_schema.key_column_usage k on k.constraint_name = t.constraint_name and k.constraint_schema = t.constraint_schema join information_schema.constraint_column_usage c on c.constraint_name = t.constraint_name and c.constraint_schema = t.constraint_schema where t.constraint_type = 'FOREIGN KEY' and t.table_schema = current_schema() and t.table_name = ? order by k.column_name",
            default => 'select "from" as col, "table" as other, "to" as target from pragma_foreign_key_list(?) order by "from"',
        };

        return array_values(array_map(static fn (array $row): array => [
            'column' => (string) $row['col'],
            'on' => (string) $row['other'],
            'references' => (string) $row['target'],
        ], $this->connection->select($sql, [$table])));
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
