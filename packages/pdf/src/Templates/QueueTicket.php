<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Document;
use Exora\Pdf\Format;

/**
 * "number", "service", "date", "waiting" (people ahead), "message".
 */
class QueueTicket extends Slip
{
    public function build(Document $pdf): void
    {
        $number = (string) $this->required('number');
        $this->top($pdf, 'Queue Number');
        $pdf->text($number, size: 40, bold: true, align: 'center');
        $this->details($pdf, [
            'Service' => $this->get('service'),
            'Date' => Format::dateTime($this->get('date')),
            'Waiting ahead' => $this->get('waiting'),
        ], 'center');
        $this->closing($pdf, 'Please wait until your number is called.');
    }
}
