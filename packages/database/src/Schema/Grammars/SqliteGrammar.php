<?php

declare(strict_types=1);

namespace Exora\Database\Schema\Grammars;

use Exora\Database\Schema\Blueprint;
use Exora\Database\Schema\ColumnDefinition;

class SqliteGrammar extends Grammar
{
    protected function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    protected function typeDefinition(ColumnDefinition $column): string
    {
        // SQLite numbers rows only for a column typed exactly like this.
        if ($column->autoIncrement && in_array($column->type, ['integer', 'bigInteger'], true)) {
            return 'integer primary key autoincrement';
        }

        return match ($column->type) {
            'increments', 'bigIncrements' => 'integer primary key autoincrement',
            'string' => 'varchar(' . ($column->parameters[0] ?? 255) . ')',
            'text', 'mediumText', 'longText', 'json' => 'text',
            'integer', 'bigInteger' => 'integer',
            'boolean' => 'integer',
            'float' => 'float',
            'double' => 'double',
            'decimal' => 'numeric',
            'timestamp', 'datetime' => 'datetime',
            'date' => 'date',
            'time' => 'time',
            'enum' => 'varchar',
            default => throw new \InvalidArgumentException("Unsupported column type [{$column->type}] for SQLite."),
        };
    }

    protected function columnSql(ColumnDefinition $column): string
    {
        $sql = $this->quote($column->name) . ' ' . $this->typeDefinition($column);

        if ($column->type === 'enum') {
            /** @var list<string> $values */
            $values = $column->parameters[0] ?? [];
            $quoted = implode(', ', array_map(fn (string $v): string => $this->literal($v), $values));
            $sql .= ' check (' . $this->quote($column->name) . " in ({$quoted}))";
        }

        $autoIncrement = $column->autoIncrement || $column->type === 'increments' || $column->type === 'bigIncrements';

        if (!$autoIncrement) {
            $sql .= $column->nullable ? ' null' : ' not null';
        }

        if ($column->hasDefault) {
            $sql .= ' default ' . ($column->useCurrent ? 'current_timestamp' : $this->literal($column->default));
        }

        if ($column->primary && !$autoIncrement) {
            $sql .= ' primary key';
        }

        return $sql;
    }

    protected function compileCreateTable(Blueprint $blueprint): string
    {
        $definitions = [];
        $constraints = [];
        $primaryColumns = [];

        foreach ($blueprint->columns as $column) {
            $definitions[] = $this->columnSql($column);

            if ($column->references !== null) {
                $constraints[] = $this->foreignKeyClause($blueprint->table, $column->name, $column->references);
            }
        }

        foreach ($blueprint->commands as $command) {
            if ($command['type'] === 'primary') {
                $primaryColumns = $command['columns'];
            }
        }

        if ($primaryColumns !== []) {
            $constraints[] = 'primary key (' . implode(', ', array_map(fn (string $c): string => $this->quote($c), $primaryColumns)) . ')';
        }

        $definitions = [...$definitions, ...$constraints];

        return 'create table ' . $this->quote($blueprint->table) . ' (' . implode(', ', $definitions) . ')';
    }

    protected function compileAddColumn(Blueprint $blueprint, ColumnDefinition $column): string
    {
        $sql = 'alter table ' . $this->quote($blueprint->table) . ' add column ' . $this->columnSql($column);

        // SQLite takes the key only as part of the new column.
        if ($column->references !== null) {
            $clause = $this->foreignKeyClause($blueprint->table, $column->name, $column->references);
            $sql .= ' ' . substr($clause, (int) strpos($clause, 'references '));
        }

        return $sql;
    }

    /**
     * The definition of a column as it stands in "create table".
     */
    public function columnDefinition(ColumnDefinition $column): string
    {
        return $this->columnSql($column);
    }

    public function compileAddPrimary(string $table, array $columns): string
    {
        throw new \LogicException("SQLite cannot add a primary key to [{$table}]; define it when the table is created.");
    }

    public function compileDropColumn(string $table, string $column): string
    {
        return 'alter table ' . $this->quote($table) . ' drop column ' . $this->quote($column);
    }

    public function compileRenameColumn(string $table, string $from, string $to): string
    {
        return 'alter table ' . $this->quote($table) . ' rename column ' . $this->quote($from) . ' to ' . $this->quote($to);
    }

    public function compileRenameTable(string $from, string $to): string
    {
        return 'alter table ' . $this->quote($from) . ' rename to ' . $this->quote($to);
    }
}
