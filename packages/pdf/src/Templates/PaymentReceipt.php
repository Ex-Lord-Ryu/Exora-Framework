<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Document;
use Exora\Pdf\Format;
use Exora\Pdf\Template;
use Exora\Pdf\Words;

/**
 * A receipt (kuitansi) on A5.
 *
 * Data: "number", "date", "received_from", "amount", "description" (what was
 * paid for), "method", "signer", "currency".
 */
class PaymentReceipt extends Template
{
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
        $amount = $this->number($this->required('amount'));
        // Small enough for a receipt to stay on one A5 sheet.
        $pdf->theme('compact')->style(['size' => 9, 'titleSize' => 16]);
        $this->start($pdf, 'Receipt');
        $this->details($pdf, [
            'Number' => $this->required('number'),
            'Date' => Format::date($this->required('date')),
            'Received from' => $this->required('received_from'),
            'Amount in words' => Words::supported() ? Words::amount($amount, $this->currency()) : '',
            'Payment for' => $this->get('description'),
            'Payment method' => $this->get('method'),
        ]);
        $pdf->space(2)->text($this->money($amount), size: 18, bold: true);
        $this->notes($pdf);
        $this->sign($pdf, [$this->label('Received by') => $this->text('signer')]);
    }
}
