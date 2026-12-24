<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Document;

/**
 * "assets", "liabilities", "equity" (label => amount). The two sides are shown
 * as they are, so a difference stays visible.
 */
class BalanceSheet extends Statement
{
    protected function heading(): string
    {
        return 'Balance Sheet';
    }

    protected function body(Document $pdf): void
    {
        $this->section($pdf, 'Assets', 'assets');
        $owed = $this->section($pdf, 'Liabilities', 'liabilities');
        $owned = $this->section($pdf, 'Equity', 'equity');
        $this->result($pdf, 'Total liabilities and equity', $owed + $owned);
    }
}
