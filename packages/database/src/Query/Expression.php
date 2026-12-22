<?php

declare(strict_types=1);

namespace Exora\Database\Query;

use Stringable;

/**
 * Raw SQL fragment that is inserted verbatim (never quoted as an identifier).
 */
class Expression implements Stringable
{
    public function __construct(protected string $value)
    {
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
