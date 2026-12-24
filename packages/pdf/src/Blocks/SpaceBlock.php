<?php

declare(strict_types=1);

namespace Exora\Pdf\Blocks;

use Exora\Pdf\Engine\Flow;

/**
 * @internal
 */
final class SpaceBlock implements Block
{
    public function __construct(private readonly float $millimetres)
    {
    }

    public function draw(Flow $flow): void
    {
        // Space is never carried over to the top of the next page.
        $flow->y += min($flow->mm($this->millimetres), max(0, $flow->remaining()));
    }
}
