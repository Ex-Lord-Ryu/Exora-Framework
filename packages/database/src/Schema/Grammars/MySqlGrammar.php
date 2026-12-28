<?php

declare(strict_types=1);

namespace Exora\Database\Schema\Grammars;

use Exora\Database\Schema\Blueprint;
use Exora\Database\Schema\ColumnDefinition;

class MySqlGrammar extends Grammar
{
    protected function quote(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    protected function literal(mixed $value): string
    {
        // A backslash escapes in MySQL text.
        return parent::literal(is_string($value) ? str_replace('\\', '\\\\', $value) : $value);
    }

    protected function typeDefinition(ColumnDefinition $column): string
    {
        $unsigned = $column->unsigned ? ' unsigned' : '';

        return match ($column->type) {
            'increments' => 'int unsigned not null auto_increment primary key',
            'bigIncrements' => 'bigint unsigned not null auto_increment primary key',
            'string' => 'varchar(' . ($column->parameters[0] ?? 255) . ')',
            'text' => 'text',
            'mediumText' => 'mediumtext',
            'longText' => 'longtext',
            'integer' => 'int' . $unsigned,
            'bigInteger' => 'bigint' . $unsigned,
            'boolean' => 'tinyint(1)',
            'float' => 'float',
            'double' => 'double',
            'decimal' => 'decimal(' . ($column->parameters[0] ?? 8) . ', ' . ($column->parameters[1] ?? 2) . ')',
            // MySQL's own timestamp ends in 2038.
            'timestamp' => 'datetime',
            'datetime' => 'datetime',
            'date' => 'date',
            'time' => 'time',
            'json' => 'json',
            'enum' => 'enum(' . implode(', ', array_map(fn (string $v): string => $this->literal($v), (array) ($column->parameters[0] ?? []))) . ')',
            default => throw new \InvalidArgumentException("Unsupported column type [{$column->type}] for MySQL."),
        };
    }

    protected function columnSql(ColumnDefinition $column): string
    {
        $autoIncrement = $column->autoIncrement || $column->type === 'increments' || $column->type === 'bigIncrements';

        $sql = $this->quote($column->name) . ' ' . $this->typeDefinition($column);

        if (!$autoIncrement || ($column->type !== 'increments' && $column->type !== 'bigIncrements')) {
            if (!in_array($column->type, ['increments', 'bigIncrements'], true)) {
                $sql .= $column->nullable ? ' null' : ' not null';
            }
        }

        if ($autoIncrement && !in_array($column->type, ['increments', 'bigIncrements'], true)) {
            $sql .= ' auto_increment primary key';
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
                $name = self::shorten($blueprint->table . '_' . $column->name . '_foreign');
                $constraints[] = 'constraint ' . $this->quote($name) . ' ' . $this->foreignKeyClause($blueprint->table, $column->name, $column->references);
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

        return 'create table ' . $this->quote($blueprint->table) . ' (' . implode(', ', $definitions) . ') engine=InnoDB default charset=utf8mb4 collate=utf8mb4_unicode_ci';
    }

    protected function compileAddColumn(Blueprint $blueprint, ColumnDefinition $column): string
    {
        $sql = 'alter table ' . $this->quote($blueprint->table) . ' add ' . $this->columnSql($column);

        if ($column->after !== null) {
            $sql .= ' after ' . $this->quote($column->after);
        }

        return $sql;
    }

    public function compileAdd(Blueprint $blueprint): array
    {
        $statements = parent::compileAdd($blueprint);

        foreach ($blueprint->columns as $column) {
            if ($column->references !== null && !$column->change) {
                $name = self::shorten($blueprint->table . '_' . $column->name . '_foreign');
                $statements[] = 'alter table ' . $this->quote($blueprint->table) . ' add constraint ' . $this->quote($name) . ' '
                    . $this->foreignKeyClause($blueprint->table, $column->name, $column->references);
            }
        }

        return $statements;
    }

    public function compileChangeColumn(Blueprint $blueprint, ColumnDefinition $column): array
    {
        return ['alter table ' . $this->quote($blueprint->table) . ' modify ' . $this->columnSql($column)];
    }

    public function compileDropIndex(string $table, string $name): string
    {
        return 'alter table ' . $this->quote($table) . ' drop index ' . $this->quote($name);
    }

    public function compileDropForeign(string $table, string $column): string
    {
        return 'alter table ' . $this->quote($table) . ' drop foreign key ' . $this->quote(self::shorten($table . '_' . $column . '_foreign'));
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
        return 'rename table ' . $this->quote($from) . ' to ' . $this->quote($to);
    }

    public function compileHasTableQuery(): string
    {
        return 'select table_name as name from information_schema.tables where table_schema = database() and table_name = ?';
    }

    public function compileColumnListingQuery(): string
    {
        return 'select column_name as name from information_schema.columns where table_schema = database() and table_name = ?';
    }
}
