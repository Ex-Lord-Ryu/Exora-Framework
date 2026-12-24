<?php

declare(strict_types=1);

namespace Exora\Pdf\Blocks;

use Exora\Pdf\Engine\Flow;

/**
 * @internal
 */
final class LineBlock implements Block
{
    public function __construct(
        private readonly ?string $color = null,
        private readonly float $thickness = 0.6,
        private readonly bool $dashed = false,
    ) {
    }

    public function draw(Flow $flow): void
    {
        $gap = $flow->mm($flow->theme->gap) / 2;
        $flow->need($gap * 2 + $this->thickness);
        $y = $flow->y + $gap;
        $flow->page?->line($flow->x, $y, $flow->x + $flow->width, $y, $this->color ?? $flow->theme->border, $this->thickness, $this->dashed);
        $flow->y += $gap * 2 + $this->thickness;
    }
}
