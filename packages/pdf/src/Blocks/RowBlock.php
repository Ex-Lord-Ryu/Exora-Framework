<?php

declare(strict_types=1);

namespace Exora\Pdf\Blocks;

use Exora\Pdf\Engine\Flow;
use Exora\Pdf\Engine\Font;

/**
 * Text at the left and a value at the right of one line, as on a receipt or a
 * financial statement.
 *
 * @internal
 */
final class RowBlock implements Block
{
    public function __construct(
        private readonly string $left,
        private readonly string $right,
        private readonly bool $bold = false,
        private readonly ?float $size = null,
        private readonly float $indent = 0,
        private readonly bool $rule = false,
    ) {
    }

    public function draw(Flow $flow): void
    {
        $theme = $flow->theme;
        $size = $this->size ?? $theme->size;
        $font = Font::of($theme->font, $this->bold);
        $lineHeight = $size * $theme->lineHeight;
        $indent = $flow->mm($this->indent);
        $right = Font::encode($this->right);
        $rightWidth = $font->width($right, $size);
        $room = max($flow->width * 0.3, $flow->width - $indent - $rightWidth - $flow->mm(2));
        $lines = $font->wrap(Font::encode($this->left), $size, $room);
        $flow->need(count($lines) * $lineHeight + ($this->rule ? 3 : 0));

        if ($this->rule) {
            $flow->page?->line($flow->x, $flow->y + 1, $flow->x + $flow->width, $flow->y + 1, $theme->border);
            $flow->y += 3;
        }

        foreach ($lines as $i => $line) {
            $baseline = TextBlock::baseline($flow->y, $size, $lineHeight);
            $flow->page?->text($flow->x + $indent, $baseline, $line, $font, $size, $theme->text);

            // The value sits on the last line of the text.
            if ($i === count($lines) - 1) {
                $flow->page?->text($flow->x + $flow->width - $rightWidth, $baseline, $right, $font, $size, $theme->text);
            }

            $flow->y += $lineHeight;
        }
    }
}
