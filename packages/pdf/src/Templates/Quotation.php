<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

/**
 * Also takes "valid_until".
 */
class Quotation extends SalesDocument
{
    protected function heading(): string
    {
        return 'Quotation';
    }

    protected function extras(): array
    {
        return ['Valid until' => 'valid_until'];
    }
}
