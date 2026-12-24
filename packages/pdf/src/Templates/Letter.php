<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Document;
use Exora\Pdf\Format;
use Exora\Pdf\Template;

/**
 * "number", "date", "place", "subject", "attachment", "recipient" (name or
 * array), "body" (text or a list of paragraphs), "signer", "position".
 */
class Letter extends Template
{
    public function build(Document $pdf): void
    {
        $body = array_values(array_map('strval', (array) $this->required('body')));
        $company = $this->get('company');

        if (is_array($company) && $company !== []) {
            /** @var array{name?: string, address?: string|list<string>, phone?: string, email?: string, logo?: string} $company */
            $pdf->header($company, false);
        }

        $pdf->metadata($this->text('subject') ?: $this->text('number'));
        $pdf->text(implode(', ', array_filter([$this->text('place'), Format::date($this->required('date'))])), align: 'right');
        $this->details($pdf, [
            'Number' => $this->get('number'),
            'Subject' => $this->get('subject'),
            'Attachment' => $this->get('attachment'),
        ]);
        $pdf->space(3);
        $this->party($pdf, 'Dear', $this->get('recipient'));
        $pdf->space(3);

        foreach ($body as $paragraph) {
            $pdf->text($paragraph);
        }

        $signer = $this->text('signer');

        if ($signer !== '') {
            $pdf->space(2)->signatures([$this->label('Sincerely') => trim($signer . "\n" . $this->text('position'))]);
        }
    }
}
