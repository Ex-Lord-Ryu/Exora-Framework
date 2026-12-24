<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Document;
use Exora\Pdf\Format;

/**
 * "number" (printed as a barcode), "plate", "vehicle", "entered_at", "message".
 */
class ParkingTicket extends Slip
{
    public function build(Document $pdf): void
    {
        $number = $this->required('number');
        $this->top($pdf, 'Parking Ticket');

        if ($this->text('plate') !== '') {
            $pdf->text($this->text('plate'), size: 18, bold: true, align: 'center');
        }

        $this->details($pdf, [
            'Vehicle' => $this->get('vehicle'),
            'Entered' => Format::dateTime($this->required('entered_at')),
        ], 'center');
        $pdf->barcode((string) $number, 12, align: 'center');
        $this->closing($pdf, 'Keep this ticket. Show it when you leave.');
    }
}
