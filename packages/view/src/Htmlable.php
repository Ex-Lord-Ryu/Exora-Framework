<?php

declare(strict_types=1);

namespace Exora\View;

/**
 * Marks a value as already-safe HTML so e() does not escape it again.
 */
interface Htmlable
{
    public function toHtml(): string;
}
