<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

/**
 * "party" is the supplier. Also takes "delivery_date".
 */
class PurchaseOrder extends SalesDocument
{
    protected function heading(): string
    {
        return 'Purchase Order';
    }

    protected function partyLabel(): string
    {
        return 'Supplier';
    }

    protected function extras(): array
    {
        return ['Delivery date' => 'delivery_date'];
    }

    protected function defaultSignatures(): array
    {
        return [$this->label('Prepared by'), $this->label('Approved by')];
    }
}
