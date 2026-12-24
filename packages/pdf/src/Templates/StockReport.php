<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Column;

/**
 * "rows" (each "code", "name", "unit", "stock", "price"; "value" is stock
 * times price when left out).
 */
class StockReport extends TableReport
{
    protected string $heading = 'Stock Report';

    protected function records(): array
    {
        return array_map(function (array $row): array {
            $row['value'] ??= $this->number($row['stock'] ?? 0) * $this->number($row['price'] ?? 0);

            return $row;
        }, parent::records());
    }

    protected function columns(): array
    {
        return parent::columns() ?: [
            'code' => Column::text($this->label('Code')),
            'name' => Column::text($this->label('Item')),
            'unit' => Column::text($this->label('Unit')),
            'stock' => Column::number($this->label('Stock')),
            'price' => Column::money($this->label('Price'), $this->currency()),
            'value' => Column::money($this->label('Value'), $this->currency()),
        ];
    }

    protected function sums(): array
    {
        return parent::sums() ?: ['value'];
    }
}
