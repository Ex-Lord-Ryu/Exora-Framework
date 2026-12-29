<?php

declare(strict_types=1);

namespace Exora\Database\Query;

class PostgresGrammar extends Grammar
{
    protected function wrapValue(string $value): string
    {
        if ($value === '*') {
            return '*';
        }

        return '"' . str_replace('"', '""', $value) . '"';
    }

    public function compileLimit(?int $limit, ?int $offset): string
    {
        $parts = [];

        if ($limit !== null) {
            $parts[] = 'limit ' . $limit;
        }

        if ($offset !== null) {
            $parts[] = 'offset ' . $offset;
        }

        return implode(' ', $parts);
    }

    /**
     * SQLite and MySQL match "like" without regard to case, and on any column
     * type; do the same here.
     *
     * @param array<string, mixed> $where
     */
    protected function whereBasic(Builder $query, array $where): string
    {
        $sql = parent::whereBasic($query, $where);

        if (!str_contains($this->operator($where['operator']), 'like')) {
            return $sql;
        }

        $column = $this->wrap($where['column']);

        return $column . '::text' . substr($sql, strlen($column));
    }

    protected function operator(string $operator): string
    {
        return str_replace('like', 'ilike', parent::operator($operator));
    }

    public function compileAggregate(Builder $query, string $function, string $column): string
    {
        // Running it without the lock would look protected and not be.
        if ((string) $query->lock !== '') {
            throw new \InvalidArgumentException("PostgreSQL cannot lock rows in {$function}(). Lock them with get() first, then calculate.");
        }

        return parent::compileAggregate($query, $function, $column);
    }

    public function compileLock(bool $skipLocked): string
    {
        return $skipLocked ? 'for update skip locked' : 'for update';
    }

    protected function datePart(string $part, string $column): string
    {
        return match ($part) {
            'month' => "cast(extract(month from {$column}) as integer)",
            'year' => "cast(extract(year from {$column}) as integer)",
            default => "cast({$column} as date)",
        };
    }
}
