<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Document;

/**
 * "operating", "investing", "financing" (label => amount, negative for money
 * going out) and "opening_balance".
 */
class CashFlowStatement extends Statement
{
    protected function heading(): string
    {
        return 'Cash Flow Statement';
    }

    protected function body(Document $pdf): void
    {
        $change = $this->section($pdf, 'Operating activities', 'operating')
            + $this->section($pdf, 'Investing activities', 'investing')
            + $this->section($pdf, 'Financing activities', 'financing');
        $opening = $this->number($this->get('opening_balance'));
        $this->result($pdf, 'Net change in cash', $change);
        $pdf->row($this->label('Opening balance'), $this->money($opening));
        $this->result($pdf, 'Closing balance', $opening + $change);
    }
}
