<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

class CashPaymentVoucher extends CashVoucher
{
    protected function heading(): string
    {
        return 'Cash Payment Voucher';
    }

    protected function partyLabel(): string
    {
        return 'Paid to';
    }
}
