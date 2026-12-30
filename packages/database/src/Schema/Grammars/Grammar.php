<?php

declare(strict_types=1);

namespace Exora\Database\Schema\Grammars;

use Exora\Database\Query\Expression;
use Exora\Database\Schema\Blueprint;
use Exora\Database\Schema\ColumnDefinition;

abstract class Grammar
{
    abstract protected function quote(string $identifier): string;

    abstract protected function typeDefinition(ColumnDefinition $column): string;

    abstract protected function compileCreateTable(Blueprint $blueprint): string;

    abstract protected function compileAddColumn(Blueprint $blueprint, ColumnDefinition $column): string;

    abstract public function compileDropColumn(string $table, string $column): string;

    abstract public function compileRenameColumn(string $table, string $from, string $to): string;

    abstract public function compileRenameTable(string $from, string $to): string;

    /**
     * @return list<string>
     */
    public function compileCreate(Blueprint $blueprint): array
    {
        return [$this->compileCreateTable($blueprint), ...$this->compileIndexes($blueprint)];
    }

    /**
     * @return list<string>
     */
    public function compileAdd(Blueprint $blueprint): array
    {
        $statements = [];

        // Keys go first: a column under one cannot be changed or dropped.
        foreach ($blueprint->drops as $drop) {
            $statements[] = $drop['type'] === 'foreign'
                ? $this->compileDropForeign($blueprint->table, $drop['name'])
                : $this->compileDropIndex($blueprint->table, $drop['name']);
        }

        foreach ($blueprint->columns as $column) {
            array_push($statements, ...($column->change
                ? $this->compileChangeColumn($blueprint, $column)
                : [$this->compileAddColumn($blueprint, $column)]));
        }

        foreach ($blueprint->dropColumns as $column) {
            $statements[] = $this->compileDropColumn($blueprint->table, $column);
        }

        foreach ($blueprint->renameColumns as $rename) {
            $statements[] = $this->compileRenameColumn($blueprint->table, $rename['from'], $rename['to']);
        }

        foreach ($blueprint->commands as $command) {
            if ($command['type'] === 'primary') {
                $statements[] = $this->compileAddPrimary($blueprint->table, $command['columns']);
            }
        }

        return [...$statements, ...$this->compileIndexes($blueprint)];
    }

    /**
     * @param list<string> $columns
     */
    public function compileAddPrimary(string $table, array $columns): string
    {
        $columns = implode(', ', array_map(fn (string $c): string => $this->quote($c), $columns));

        return 'alter table ' . $this->quote($table) . " add primary key ({$columns})";
    }

    /**
     * @return list<string>
     */
    public function compileChangeColumn(Blueprint $blueprint, ColumnDefinition $column): array
    {
        throw new \LogicException('This database cannot change a column with a statement.');
    }

    public function compileDropIndex(string $table, string $name): string
    {
        return 'drop index ' . $this->quote($name);
    }

    public function compileDropForeign(string $table, string $column): string
    {
        throw new \LogicException('This database cannot drop a foreign key with a statement.');
    }

    /**
     * @return list<string>
     */
    public function compileIndexes(Blueprint $blueprint): array
    {
        $statements = [];
        $table = $this->quote($blueprint->table);

        foreach ($blueprint->columns as $column) {
            if ($column->unique) {
                $name = $this->indexName($blueprint->table, [$column->name], 'unique');
                $statements[] = 'create unique index ' . $this->quote($name) . " on {$table} (" . $this->quote($column->name) . ')';
            } elseif ($column->index) {
                $name = $this->indexName($blueprint->table, [$column->name], 'index');
                $statements[] = 'create index ' . $this->quote($name) . " on {$table} (" . $this->quote($column->name) . ')';
            }
        }

        foreach ($blueprint->commands as $command) {
            if ($command['type'] === 'index' || $command['type'] === 'unique') {
                $name = $command['name'] ?? $this->indexName($blueprint->table, $command['columns'], $command['type']);
                $columns = implode(', ', array_map(fn (string $c): string => $this->quote($c), $command['columns']));
                $unique = $command['type'] === 'unique' ? 'unique ' : '';
                $statements[] = 'create ' . $unique . 'index ' . $this->quote($name) . " on {$table} ({$columns})";
            }
        }

        return $statements;
    }

    /**
     * @param list<string> $columns
     */
    public function indexName(string $table, array $columns, string $type): string
    {
        return self::shorten($table . '_' . implode('_', $columns) . '_' . $type);
    }

    /**
     * MySQL allows 64 characters in a name, PostgreSQL 63.
     */
    public static function shorten(string $name): string
    {
        return strlen($name) <= 63 ? $name : substr($name, 0, 54) . '_' . substr(md5($name), 0, 8);
    }

    public function compileDrop(string $table): string
    {
        return 'drop table ' . $this->quote($table);
    }

    public function compileDropIfExists(string $table): string
    {
        return 'drop table if exists ' . $this->quote($table);
    }

    public function compileHasTableQuery(): string
    {
        return 'select name from sqlite_master where type = \'table\' and name = ?';
    }

    public function compileColumnListingQuery(): string
    {
        return 'select name from pragma_table_info(?)';
    }

    protected function literal(mixed $value): string
    {
        if ($value instanceof Expression) {
            return $value->getValue();
        }

        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return "'" . str_replace("'", "''", (string) $value) . "'";
    }

    /**
     * @param array{table: string, column: string, onDelete: ?string, onUpdate: ?string} $references
     */
    protected function foreignKeyClause(string $table, string $column, array $references): string
    {
        $sql = 'foreign key (' . $this->quote($column) . ') references ' . $this->quote($references['table'])
            . ' (' . $this->quote($references['column']) . ')';

        if ($references['onDelete'] !== null) {
            $sql .= ' on delete ' . $references['onDelete'];
        }

        if ($references['onUpdate'] !== null) {
            $sql .= ' on update ' . $references['onUpdate'];
        }

        return $sql;
    }
}
