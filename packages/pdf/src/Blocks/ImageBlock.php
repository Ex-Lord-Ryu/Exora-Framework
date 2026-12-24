<?php

declare(strict_types=1);

namespace Exora\Pdf\Blocks;

use Exora\Pdf\Engine\Flow;
use Exora\Pdf\Engine\Picture;

/**
 * @internal
 */
final class ImageBlock implements Block
{
    /**
     * @param ?float $width  millimetres
     * @param ?float $height millimetres
     */
    public function __construct(
        private readonly Picture $picture,
        private readonly ?float $width = null,
        private readonly ?float $height = null,
        private readonly string $align = 'left',
    ) {
    }

    public function draw(Flow $flow): void
    {
        [$width, $height] = $this->size($flow);
        $flow->need($height);
        $flow->page?->picture($this->picture, TextBlock::position($this->align, $flow->x, $flow->width, $width), $flow->y, $width, $height);
        $flow->y += $height;
    }

    /**
     * The drawn size in points: what was asked, proportions kept, never more
     * than the room. Left unsized, the picture is shown at 96 dots per inch.
     *
     * @return array{float, float}
     */
    private function size(Flow $flow): array
    {
        $ratio = $this->picture->height / $this->picture->width;
        $width = match (true) {
            $this->width !== null => $flow->mm($this->width),
            $this->height !== null => $flow->mm($this->height) / $ratio,
            default => $this->picture->width * 0.75,
        };

        // Both given: fit inside that box.
        if ($this->height !== null) {
            $width = min($width, $flow->mm($this->height) / $ratio);
        }

        $height = $width * $ratio;
        $scale = min(1, $flow->width / $width, is_finite($flow->bottom) ? $flow->pageRoom() / $height : 1);

        return [$width * $scale, $height * $scale];
    }
}
