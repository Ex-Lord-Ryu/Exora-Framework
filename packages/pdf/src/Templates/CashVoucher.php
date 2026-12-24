<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Column;
use Exora\Pdf\Document;
use Exora\Pdf\Format;
use Exora\Pdf\Template;

/**
 * Money in or out of the till, on A5.
 *
 * Data: "number", "date", "party", "lines" (each "description", "amount", and
 * optionally "account"), "currency".
 */
abstract class CashVoucher extends Template
{
    abstract protected function heading(): string;

    abstract protected function partyLabel(): string;

    public function paper(): string
    {
        return 'A5';
    }

    public function orientation(): string
    {
        return 'landscape';
    }

    public function build(Document $pdf): void
    {
        $lines = $this->rows('lines');
        $total = array_sum(array_map(fn (array $line): float => $this->number($line['amount'] ?? 0), $lines));
        $columns = [];

        if (array_filter(array_column($lines, 'account')) !== []) {
            $columns['account'] = Column::text($this->label('Account'));
        }

        $columns['description'] = Column::text($this->label('Description'));
        $columns['amount'] = Column::money($this->label('Amount'), $this->currency());

        $pdf->theme('compact');
        $this->start($pdf, $this->heading());
        $this->details($pdf, [
            'Number' => $this->required('number'),
            'Date' => Format::date($this->required('date')),
            $this->partyLabel() => $this->get('party'),
        ]);
        $pdf->table($lines, $columns)->totals([$this->label('Total') => $total], $this->currency());
        $this->words($pdf, $total);
        $this->notes($pdf);
        $this->sign($pdf, [$this->label('Prepared by'), $this->label('Approved by'), $this->label('Received by')]);
    }
}
