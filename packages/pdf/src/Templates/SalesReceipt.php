<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Content;
use Exora\Pdf\Document;
use Exora\Pdf\Format;

/**
 * "number", "date", "cashier", "items" (each "name", "quantity", "price",
 * "amount"), "totals" (label => amount), "paid", "change", "message", "qr".
 */
class SalesReceipt extends Slip
{
    public function build(Document $pdf): void
    {
        $items = $this->rows('items');
        $this->top($pdf, 'Sales Receipt');
        $pdf->group(function (Content $lines): void {
            $lines->row($this->text('number'), Format::dateTime($this->get('date')));

            if ($this->text('cashier') !== '') {
                $lines->row($this->label('Cashier') . ': ' . $this->text('cashier'));
            }
        });
        $sum = 0.0;
        $pdf->line(dashed: true)->group(function (Content $lines) use ($items, &$sum): void {
            foreach ($items as $item) {
                $quantity = $this->number($item['quantity'] ?? 1);
                $amount = $this->number($item['amount'] ?? $quantity * $this->number($item['price'] ?? 0));
                $sum += $amount;
                $lines->row((string) ($item['name'] ?? ''));
                $count = Format::number($quantity, $quantity === floor($quantity) ? 0 : 2);
                $lines->row($count . ' x ' . $this->money($item['price'] ?? $amount), $this->money($amount), indent: 2);
            }
        })->line(dashed: true);

        $totals = $this->get('totals');
        $totals = is_array($totals) && $totals !== [] ? $totals : [$this->label('Total') => $sum];
        $pdf->group(function (Content $lines) use ($totals): void {
            $last = array_key_last($totals);

            foreach ($totals as $label => $amount) {
                $lines->row((string) $label, $this->money($amount), bold: $label === $last);
            }

            foreach (['paid' => 'Paid', 'change' => 'Change'] as $key => $label) {
                if ($this->get($key) !== null) {
                    $lines->row($this->label($label), $this->money($this->get($key)));
                }
            }
        });

        if ($this->text('qr') !== '') {
            $pdf->qr($this->text('qr'), 28, 'center');
        }

        $this->closing($pdf, 'Thank you');
    }
}
