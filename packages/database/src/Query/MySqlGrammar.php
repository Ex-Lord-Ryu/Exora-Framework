<?php

declare(strict_types=1);

namespace Exora\Database\Query;

class MySqlGrammar extends Grammar
{
    protected function wrapValue(string $value): string
    {
        if ($value === '*') {
            return '*';
        }

        return '`' . str_replace('`', '``', $value) . '`';
    }

    public function compileLimit(?int $limit, ?int $offset): string
    {
        if ($limit === null && $offset === null) {
            return '';
        }

        if ($limit !== null && $offset !== null) {
            return "limit {$limit} offset {$offset}";
        }

        if ($offset !== null) {
            return 'limit 18446744073709551615 offset ' . $offset;
        }

        return 'limit ' . (int) $limit;
    }

    public function compileInsertOrIgnore(Builder $query, array $rows): string
    {
        return (string) preg_replace('/^insert into/', 'insert ignore into', $this->compileInsertBatch($query, $rows));
    }

    public function compileUpsert(Builder $query, array $rows, array $uniqueBy, array $update): string
    {
        // MySQL picks the key itself; values() is also what MariaDB knows.
        $changes = implode(', ', array_map(fn (string $column): string => $this->wrap($column) . ' = values(' . $this->wrap($column) . ')', $update));

        return $this->compileInsertBatch($query, $rows) . " on duplicate key update {$changes}";
    }

    public function compileLock(bool $skipLocked): string
    {
        return $skipLocked ? 'for update skip locked' : 'for update';
    }

    protected function datePart(string $part, string $column): string
    {
        return match ($part) {
            'month' => "month({$column})",
            'year' => "year({$column})",
            default => "date({$column})",
        };
    }
}
