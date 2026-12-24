<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

/**
 * Goods without prices. Also takes "reference", the order's number.
 */
class DeliveryNote extends SalesDocument
{
    protected function heading(): string
    {
        return 'Delivery Note';
    }

    protected function extras(): array
    {
        return ['Reference' => 'reference'];
    }

    protected function priced(): bool
    {
        return false;
    }

    protected function defaultSignatures(): array
    {
        return [$this->label('Sender'), $this->label('Driver'), $this->label('Receiver')];
    }
}
