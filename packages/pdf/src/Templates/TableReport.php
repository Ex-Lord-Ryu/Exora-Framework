<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Column;
use Exora\Pdf\Document;
use Exora\Pdf\Template;

/**
 * Any list as a report: "rows", "columns" (key => label or Column), "period",
 * "group_by", "sum" (keys to add up).
 */
class TableReport extends Template
{
    protected string $heading = 'Report';

    public function orientation(): string
    {
        return $this->text('orientation') ?: 'portrait';
    }

    /**
     * @return array<array-key, Column|string>
     */
    protected function columns(): array
    {
        /** @var array<array-key, Column|string> $columns */
        $columns = (array) $this->get('columns', []);

        return $columns;
    }

    /**
     * @return list<string>
     */
    protected function sums(): array
    {
        return array_values(array_map('strval', (array) $this->get('sum', [])));
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    protected function records(): array
    {
        return $this->rows('rows');
    }

    public function build(Document $pdf): void
    {
        $rows = $this->records();
        $this->start($pdf, $this->heading);
        $this->details($pdf, ['Period' => $this->get('period')]);
        $pdf->table($rows, $this->columns(), $this->text('group_by') ?: null, $this->sums());
        $this->notes($pdf);
        $this->sign($pdf, []);
    }
}
