<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Column;
use Exora\Pdf\Content;
use Exora\Pdf\Document;
use Exora\Pdf\Template;

/**
 * Parties, items, totals, and signatures.
 *
 * Data: "number", "date", "items" (each "name", "quantity", "price", and
 * optionally "unit" and "amount"), "party" (name or array), "currency",
 * "totals" (label => amount; without it, the sum of the items), "signer".
 */
abstract class SalesDocument extends Template
{
    abstract protected function heading(): string;

    protected function partyLabel(): string
    {
        return 'To';
    }

    /**
     * @return array<string, string> English label => data key, under the number and date
     */
    protected function extras(): array
    {
        return [];
    }

    protected function priced(): bool
    {
        return true;
    }

    /**
     * @return array<array-key, string>
     */
    protected function defaultSignatures(): array
    {
        return [$this->label('Regards') => $this->text('signer')];
    }

    public function build(Document $pdf): void
    {
        $items = [];
        $sum = 0.0;

        foreach ($this->rows('items') as $item) {
            $item['amount'] ??= $this->number($item['quantity'] ?? 1) * $this->number($item['price'] ?? 0);
            $sum += $this->number($item['amount']);
            $items[] = $item;
        }

        $this->start($pdf, $this->heading());
        $details = ['Number' => $this->required('number'), 'Date' => \Exora\Pdf\Format::date($this->required('date'))];

        foreach ($this->extras() as $label => $key) {
            $details[$label] = \Exora\Pdf\Format::date($this->get($key));
        }

        $pdf->columns([
            fn (Content $left) => $this->party($left, $this->partyLabel(), $this->get('party')),
            fn (Content $right) => $this->details($right, $details, 'right'),
        ]);
        $pdf->table($items, $this->columnsFor($items));

        if ($this->priced()) {
            $totals = $this->get('totals');
            $totals = is_array($totals) && $totals !== [] ? $totals : [$this->label('Total') => $sum];
            $pdf->totals($totals, $this->currency());
            $final = $totals[array_key_last($totals)];

            if (is_numeric($final)) {
                $this->words($pdf, (float) $final);
            }
        }

        $this->notes($pdf);
        $this->sign($pdf, $this->defaultSignatures());
    }

    /**
     * @param list<array<array-key, mixed>> $items
     *
     * @return array<string, Column>
     */
    protected function columnsFor(array $items): array
    {
        $columns = ['name' => Column::text($this->label('Item')), 'quantity' => Column::number($this->label('Qty'))->format(
            static fn (mixed $value): string => is_numeric($value)
                ? \Exora\Pdf\Format::number($value, (float) $value === floor((float) $value) ? 0 : 2)
                : (string) (is_scalar($value) ? $value : ''),
        )];

        if (array_filter(array_column($items, 'unit')) !== []) {
            $columns['unit'] = Column::text($this->label('Unit'));
        }

        if ($this->priced()) {
            $columns['price'] = Column::money($this->label('Price'), $this->currency());
            $columns['amount'] = Column::money($this->label('Amount'), $this->currency());
        }

        return $columns;
    }
}
