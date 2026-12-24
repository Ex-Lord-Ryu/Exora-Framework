<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Document;

/**
 * "revenue", "cost_of_sales", "expenses" (label => amount), "tax", and "net"
 * to show your own result.
 */
class IncomeStatement extends Statement
{
    protected function heading(): string
    {
        return 'Income Statement';
    }

    protected function body(Document $pdf): void
    {
        $revenue = $this->section($pdf, 'Revenue', 'revenue');
        $cost = $this->section($pdf, 'Cost of sales', 'cost_of_sales');

        if ($this->get('cost_of_sales') !== null) {
            $this->result($pdf, 'Gross profit', $revenue - $cost);
        }

        $before = $revenue - $cost - $this->section($pdf, 'Expenses', 'expenses');
        $tax = $this->get('tax');

        if ($tax !== null) {
            $this->result($pdf, 'Income before tax', $before);
            $pdf->row($this->label('Tax'), $this->money($tax));
        }

        $net = $this->get('net');
        $this->result($pdf, 'Net income', is_numeric($net) ? (float) $net : $before - $this->number($tax));
    }
}
