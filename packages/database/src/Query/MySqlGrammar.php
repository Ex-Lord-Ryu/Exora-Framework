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

    public function compileLock(bool $skipLocked): string
    {
        return $skipLocked ? 'for update skip locked' : 'for update';
    }
}
