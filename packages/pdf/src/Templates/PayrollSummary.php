<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Column;
use Exora\Pdf\Document;
use Exora\Pdf\Template;

/**
 * Everyone's pay for a period, grouped by department when there is one.
 *
 * Data: "period", "employees" (each "name", "earnings", "deductions", and
 * optionally "net", "position", "department"), "currency".
 */
class PayrollSummary extends Template
{
    public function orientation(): string
    {
        return 'landscape';
    }

    public function build(Document $pdf): void
    {
        $employees = [];

        foreach ($this->rows('employees') as $employee) {
            $employee['net'] ??= $this->number($employee['earnings'] ?? 0) - $this->number($employee['deductions'] ?? 0);
            $employees[] = $employee;
        }

        $columns = ['name' => Column::text($this->label('Name'))];

        if (array_filter(array_column($employees, 'position')) !== []) {
            $columns['position'] = Column::text($this->label('Position'));
        }

        foreach (['earnings' => 'Earnings', 'deductions' => 'Deductions', 'net' => 'Net pay'] as $key => $label) {
            $columns[$key] = Column::money($this->label($label), $this->currency());
        }

        $grouped = array_filter(array_column($employees, 'department')) !== [];

        $this->start($pdf, 'Payroll Summary');
        $this->details($pdf, ['Period' => $this->required('period')]);
        $pdf->table($employees, $columns, $grouped ? 'department' : null, ['earnings', 'deductions', 'net']);
        $this->notes($pdf);
        $this->sign($pdf, [$this->label('Prepared by'), $this->label('Approved by')]);
    }
}
