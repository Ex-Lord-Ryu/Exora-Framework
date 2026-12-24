<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

/**
 * Also takes "due_date" and "reference".
 */
class Invoice extends SalesDocument
{
    protected function heading(): string
    {
        return 'Invoice';
    }

    protected function extras(): array
    {
        return ['Due date' => 'due_date', 'Reference' => 'reference'];
    }
}
