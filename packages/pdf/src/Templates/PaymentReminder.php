<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Column;
use Exora\Pdf\Content;
use Exora\Pdf\Document;
use Exora\Pdf\Format;
use Exora\Pdf\Template;

/**
 * Data: "number", "date", "party", "invoices" (each "number", "date",
 * "due_date", "amount"), "message", "signer", "currency".
 */
class PaymentReminder extends Template
{
    public function build(Document $pdf): void
    {
        $invoices = $this->rows('invoices');
        $total = array_sum(array_map(fn (array $invoice): float => $this->number($invoice['amount'] ?? 0), $invoices));
        $date = static fn (mixed $value): string => Format::date($value);

        $this->start($pdf, 'Payment Reminder');
        $pdf->columns([
            fn (Content $left) => $this->party($left, 'To', $this->get('party')),
            fn (Content $right) => $this->details($right, ['Number' => $this->get('number'), 'Date' => Format::date($this->required('date'))], 'right'),
        ]);
        $pdf->text($this->text('message') ?: $this->label('Our records show that the invoices below have not been paid. Please arrange payment soon. If you have already paid, please ignore this letter.'));
        $pdf->table($invoices, [
            'number' => Column::text($this->label('Number')),
            'date' => Column::text($this->label('Date'))->format($date),
            'due_date' => Column::text($this->label('Due date'))->format($date),
            'amount' => Column::money($this->label('Amount'), $this->currency()),
        ]);
        $pdf->totals([$this->label('Total') => $total], $this->currency());
        $this->words($pdf, $total);
        $this->notes($pdf);
        $this->sign($pdf, [$this->label('Regards') => $this->text('signer')]);
    }
}
