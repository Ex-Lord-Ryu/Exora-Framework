<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

/**
 * A holiday allowance or bonus, with the same data as a payslip.
 */
class BonusSlip extends Payslip
{
    protected string $heading = 'Bonus Slip';

    protected string $netLabel = 'Total received';
}
