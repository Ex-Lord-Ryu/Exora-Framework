<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Column;
use Exora\Pdf\Document;
use Exora\Pdf\Format;
use Exora\Pdf\Template;

/**
 * One account. "account", "period", "opening_balance", "entries" (each "date",
 * "reference", "description", "debit", "credit", and "balance" if you keep
 * your own; otherwise it runs as debit less credit).
 */
class GeneralLedger extends Template
{
    public function build(Document $pdf): void
    {
        $opening = $this->number($this->get('opening_balance'));
        $balance = $opening;
        $entries = [];

        foreach ($this->rows('entries') as $entry) {
            $balance += $this->number($entry['debit'] ?? 0) - $this->number($entry['credit'] ?? 0);
            $entry['balance'] ??= $balance;
            $entries[] = $entry;
        }

        $this->start($pdf, 'General Ledger');
        $this->details($pdf, [
            'Account' => $this->required('account'),
            'Period' => $this->required('period'),
            'Opening balance' => $this->money($opening),
        ]);
        $money = fn (string $label): Column => Column::money($this->label($label), $this->currency());
        $pdf->table($entries, [
            'date' => Column::text($this->label('Date'))->format(static fn (mixed $value): string => Format::date($value)),
            'reference' => Column::text($this->label('Reference')),
            'description' => Column::text($this->label('Description')),
            'debit' => $money('Debit'),
            'credit' => $money('Credit'),
            'balance' => $money('Balance'),
        ], sum: ['debit', 'credit']);
        $this->notes($pdf);
        $this->sign($pdf, []);
    }
}
