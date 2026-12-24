<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Document;
use Exora\Pdf\Template;

/**
 * Something printed on a 58 or 80 mm roll: set "paper" to "58mm" for the
 * narrow one.
 */
abstract class Slip extends Template
{
    public function paper(): string
    {
        return $this->text('paper') ?: '80mm';
    }

    /**
     * Company name and, under it, the slip's name, both centred.
     */
    protected function top(Document $pdf, string $title): void
    {
        $title = $this->text('title') ?: $this->label($title);
        $company = $this->get('company');

        if (is_array($company) && $company !== []) {
            /** @var array{name?: string, address?: string|list<string>, phone?: string, email?: string, logo?: string} $company */
            $pdf->header($company);
        }

        $pdf->metadata(trim($title . ' ' . $this->text('number')))->text($title, bold: true, align: 'center');
    }

    protected function closing(Document $pdf, string $default): void
    {
        $pdf->line(dashed: true)->text($this->text('message') ?: $this->label($default), align: 'center');
    }
}
