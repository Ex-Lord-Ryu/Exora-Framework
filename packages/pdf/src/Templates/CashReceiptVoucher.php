<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

class CashReceiptVoucher extends CashVoucher
{
    protected function heading(): string
    {
        return 'Cash Receipt Voucher';
    }

    protected function partyLabel(): string
    {
        return 'Received from';
    }
}
