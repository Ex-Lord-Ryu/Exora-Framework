<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Column;
use Exora\Pdf\Format;

/**
 * "rows" (each "date", "number", "customer", "amount"). Change "columns" and
 * "sum" in the data for other fields.
 */
class SalesReport extends TableReport
{
    protected string $heading = 'Sales Report';

    protected function columns(): array
    {
        return parent::columns() ?: [
            'date' => Column::text($this->label('Date'))->format(static fn (mixed $value): string => Format::date($value)),
            'number' => Column::text($this->label('Number')),
            'customer' => Column::text($this->label('Customer')),
            'amount' => Column::money($this->label('Amount'), $this->currency()),
        ];
    }

    protected function sums(): array
    {
        return parent::sums() ?: ['amount'];
    }
}
