<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

/**
 * Also takes "reference", the number of the invoice being corrected.
 */
class CreditNote extends SalesDocument
{
    protected function heading(): string
    {
        return 'Credit Note';
    }

    protected function extras(): array
    {
        return ['Reference' => 'reference'];
    }

    protected function defaultSignatures(): array
    {
        return [$this->label('Prepared by'), $this->label('Approved by')];
    }
}
