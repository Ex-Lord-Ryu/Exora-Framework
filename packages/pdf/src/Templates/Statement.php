<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Content;
use Exora\Pdf\Document;
use Exora\Pdf\Template;

/**
 * Sections of "label => amount" lines with their totals. The amounts and any
 * balance are the application's; this only adds up what it shows.
 *
 * Data: "period", "currency", and the template's sections.
 */
abstract class Statement extends Template
{
    abstract protected function heading(): string;

    abstract protected function body(Document $pdf): void;

    public function build(Document $pdf): void
    {
        $this->start($pdf, $this->heading());
        $this->details($pdf, ['Period' => $this->required('period')]);
        $this->body($pdf);
        $this->notes($pdf);
        $this->sign($pdf, []);
    }

    /**
     * A heading, the lines, and their total.
     */
    protected function section(Content $content, string $title, string $key): float
    {
        $lines = (array) $this->get($key, []);
        $total = array_sum(array_map(fn (mixed $amount): float => $this->number($amount), $lines));

        if ($lines === []) {
            return 0.0;
        }

        $label = $this->label($title);
        $content->group(function (Content $group) use ($label, $lines, $total): void {
            $group->heading($label);

            foreach ($lines as $name => $amount) {
                $group->row((string) $name, $this->money($amount), indent: 4);
            }

            $group->row($this->label('Total') . ' ' . $label, $this->money($total), bold: true, rule: true);
        });

        return $total;
    }

    protected function result(Content $content, string $title, float $amount): void
    {
        $content->row($this->label($title), $this->money($amount), bold: true, size: 11, rule: true);
    }
}
