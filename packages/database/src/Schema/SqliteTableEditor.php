<?php

declare(strict_types=1);

namespace Exora\Database\Schema;

use Exora\Database\Connection;
use Exora\Database\DatabaseException;
use Exora\Database\Schema\Grammars\SqliteGrammar;

/**
 * SQLite cannot redefine a column or drop a foreign key with ALTER TABLE. This
 * edits the stored "create table" instead (sqlite.org/lang_altertable.html),
 * which moves no row and so triggers no cascade.
 */
class SqliteTableEditor
{
    public function __construct(private readonly Connection $connection, private readonly string $table)
    {
    }

    public function changeColumn(ColumnDefinition $column): void
    {
        $name = str_replace('"', '""', $column->name);

        if (!$column->nullable && $this->connection->selectOne('select 1 as x from "' . str_replace('"', '""', $this->table) . "\" where \"{$name}\" is null limit 1") !== null) {
            throw new DatabaseException("Column [{$column->name}] holds nulls and cannot become \"not null\".");
        }

        $this->edit(function (array $parts) use ($column): array {
            foreach ($parts as $i => $part) {
                if ($this->nameOf($part) !== $column->name) {
                    continue;
                }

                if (stripos($part, 'primary key') !== false) {
                    throw new DatabaseException("Column [{$column->name}] is the primary key and cannot be changed.");
                }

                $keep = stripos($part, ' references ');
                $parts[$i] = (new SqliteGrammar())->columnDefinition($column) . ($keep === false ? '' : substr($part, $keep));

                return $parts;
            }

            throw new DatabaseException("Table [{$this->table}] has no column [{$column->name}].");
        });
    }

    public function dropForeign(string $column): void
    {
        $this->edit(function (array $parts) use ($column): array {
            $left = [];
            $found = false;

            foreach ($parts as $part) {
                if (preg_match('/^(constraint \S+ )?foreign key \("?' . preg_quote($column, '/') . '"?\)/i', $part) === 1) {
                    $found = true;
                    continue;
                }

                if ($this->nameOf($part) === $column && ($at = stripos($part, ' references ')) !== false) {
                    $part = substr($part, 0, $at);
                    $found = true;
                }

                $left[] = $part;
            }

            return $found ? $left : throw new DatabaseException("Column [{$column}] of [{$this->table}] has no foreign key.");
        });
    }

    private function nameOf(string $part): string
    {
        return preg_match('/^(?:"((?:[^"]|"")+)"|(\w+))/', $part, $match) === 1 ? str_replace('""', '"', $match[2] ?? $match[1]) : '';
    }

    /**
     * @param \Closure(list<string>): list<string> $change
     */
    private function edit(\Closure $change): void
    {
        $row = $this->connection->selectOne("select sql from sqlite_master where type = 'table' and name = ?", [$this->table]);
        $sql = (string) ($row['sql'] ?? '');
        $open = strpos($sql, '(');
        $close = strrpos($sql, ')');

        if ($open === false || $close === false) {
            throw new DatabaseException("Table [{$this->table}] does not exist.");
        }

        $new = substr($sql, 0, $open + 1) . implode(', ', $change($this->split(substr($sql, $open + 1, $close - $open - 1)))) . substr($sql, $close);
        $version = $this->connection->selectOne('pragma schema_version');
        $this->connection->statement('pragma writable_schema = on');

        try {
            $this->connection->affectingStatement("update sqlite_master set sql = ? where type = 'table' and name = ?", [$new, $this->table]);
            // Makes every connection read the new definition.
            $this->connection->statement('pragma schema_version = ' . ((int) (array_values((array) $version)[0] ?? 0) + 1));
        } finally {
            $this->connection->statement('pragma writable_schema = reset');
        }

        $this->connection->statement('reindex "' . str_replace('"', '""', $this->table) . '"');
    }

    /**
     * Cut at the commas that are not inside brackets or quotes.
     *
     * @return list<string>
     */
    private function split(string $body): array
    {
        preg_match_all('/(?:\'[^\']*\'|"[^"]*"|`[^`]*`|\((?:[^()\'"]+|\'[^\']*\'|"[^"]*"|(?R))*\)|[^,()\'"`])+/', $body, $matches);

        return array_values(array_filter(array_map('trim', $matches[0]), static fn (string $part): bool => $part !== ''));
    }
}
