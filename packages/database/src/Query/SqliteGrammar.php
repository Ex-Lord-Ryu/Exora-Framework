<?php

declare(strict_types=1);

namespace Exora\Database\Query;

class SqliteGrammar extends Grammar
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
        if ($limit === null && $offset === null) {
            return '';
        }

        if ($limit !== null && $offset !== null) {
            return "limit {$limit} offset {$offset}";
        }

        if ($offset !== null) {
            return 'limit -1 offset ' . $offset;
        }

        return 'limit ' . (int) $limit;
    }
}
