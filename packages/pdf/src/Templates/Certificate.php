<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Document;
use Exora\Pdf\Format;
use Exora\Pdf\Template;

/**
 * "name", "description", "number", "date", "place", "signatures" (role =>
 * name), "company".
 */
class Certificate extends Template
{
    public function orientation(): string
    {
        return 'landscape';
    }

    public function build(Document $pdf): void
    {
        $name = (string) $this->required('name');
        $title = $this->text('title') ?: $this->label('Certificate');
        $company = (array) $this->get('company', []);

        $pdf->style(['margin' => 22, 'titleSize' => 38])->frame()->metadata(trim($title . ' ' . $name))->space(6);

        if (($company['logo'] ?? '') !== '') {
            $pdf->image((string) $company['logo'], height: 18, align: 'center');
        }

        if (($company['name'] ?? '') !== '') {
            $pdf->text((string) $company['name'], size: 14, bold: true, align: 'center');
        }

        $pdf->space(6)->title($title, 'center');

        if ($this->text('number') !== '') {
            $pdf->text($this->label('Number') . ': ' . $this->text('number'), color: 'muted', align: 'center');
        }

        $pdf->space(5)->text($this->label('This certificate is given to'), size: 12, align: 'center')
            ->text($name, size: 28, bold: true, align: 'center')
            ->space(3)
            ->text($this->text('description'), size: 12, align: 'center')
            ->space(5)
            ->text(implode(', ', array_filter([$this->text('place'), Format::date($this->get('date'))])), align: 'center');
        $people = $this->get('signatures');

        if (is_array($people) && $people !== []) {
            /** @var array<array-key, string> $people */
            $pdf->signatures($people, 'center');
        }
    }
}
