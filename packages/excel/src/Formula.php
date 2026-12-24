<?php

declare(strict_types=1);

namespace Exora\Excel;

/**
 * A formula your code chose, made with Excel::formula(). Ordinary text is never
 * treated as one, whatever it starts with.
 *
 * "{row}" stands for the number of the row the formula is in.
 */
final class Formula
{
    public function __construct(public readonly string $expression)
    {
    }
}
