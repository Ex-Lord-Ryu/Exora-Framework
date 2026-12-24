<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Content;
use Exora\Pdf\Document;
use Exora\Pdf\Format;

/**
 * "date", "reference", "from", "to", "bank", "account", "amount", "fee",
 * "status", "message", "qr".
 */
class TransferReceipt extends Slip
{
    public function build(Document $pdf): void
    {
        $amount = $this->number($this->required('amount'));
        $fee = $this->number($this->get('fee'));
        $this->top($pdf, 'Transfer Receipt');
        $details = [
            'Date' => Format::dateTime($this->required('date')),
            'Reference' => $this->get('reference'),
            'From' => $this->get('from'),
            'To' => $this->required('to'),
            'Bank' => $this->get('bank'),
            'Account number' => $this->get('account'),
            'Status' => $this->get('status'),
        ];
        $pdf->line(dashed: true);
        $this->details($pdf, $details);
        $pdf->line(dashed: true)->group(function (Content $lines) use ($amount, $fee): void {
            $lines->row($this->label('Amount'), $this->money($amount));

            if ($fee !== 0.0) {
                $lines->row($this->label('Fee'), $this->money($fee));
            }

            $lines->row($this->label('Total'), $this->money($amount + $fee), bold: true);
        });

        if ($this->text('qr') !== '') {
            $pdf->qr($this->text('qr'), 28, 'center');
        }

        $this->closing($pdf, 'Thank you');
    }
}
