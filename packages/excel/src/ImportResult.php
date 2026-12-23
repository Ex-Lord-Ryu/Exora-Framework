<?php

declare(strict_types=1);

namespace Exora\Excel;

/**
 * The outcome of Excel::import().
 */
class ImportResult
{
    /**
     * @param int $imported rows saved; 0 when any row failed
     * @param array<int, list<string>> $errors messages per spreadsheet row number
     */
    public function __construct(
        public readonly int $imported,
        public readonly array $errors = [],
    ) {
    }

    public function successful(): bool
    {
        return $this->errors === [];
    }
}
