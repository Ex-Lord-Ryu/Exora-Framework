<?php

declare(strict_types=1);

namespace Exora\Pdf\Blocks;

use Exora\Pdf\Engine\Flow;
use Exora\Pdf\Engine\Font;

/**
 * Sums at the right, the last one standing out. Kept on one page.
 *
 * @internal
 */
final class TotalsBlock implements Block
{
    /**
     * @param array<string, string> $lines label => amount
     */
    public function __construct(private readonly array $lines)
    {
    }

    public function draw(Flow $flow): void
    {
        $theme = $flow->theme;
        $size = $theme->size;
        $font = Font::of($theme->font);
        $bold = Font::of($theme->font, true);
        $lineHeight = $size * $theme->lineHeight * 1.1;
        $padding = $flow->mm($theme->cellPadding);
        [$labels, $amounts] = [0.0, 0.0];

        foreach ($this->lines as $label => $amount) {
            $labels = max($labels, $bold->width(Font::encode((string) $label), $size));
            $amounts = max($amounts, $bold->width(Font::encode($amount), $size));
        }

        $width = min($flow->width, max($flow->width * 0.4, $labels + $amounts + $flow->mm(8) + 2 * $padding));
        $left = $flow->x + $flow->width - $width;
        $right = $flow->x + $flow->width;
        $flow->need(count($this->lines) * $lineHeight + $padding);
        $last = array_key_last($this->lines);

        foreach ($this->lines as $label => $amount) {
            $strong = $label === $last;
            $face = $strong ? $bold : $font;

            if ($strong) {
                $flow->page?->line($left, $flow->y + $padding / 2, $right, $flow->y + $padding / 2, $theme->accent, 1);
                $flow->y += $padding;
            }

            $baseline = TextBlock::baseline($flow->y, $size, $lineHeight);
            $flow->page?->text($left + $padding, $baseline, Font::encode((string) $label), $face, $size, $strong ? $theme->text : $theme->muted);
            $text = Font::encode($amount);
            $flow->page?->text($right - $padding - $face->width($text, $size), $baseline, $text, $face, $size, $theme->text);
            $flow->y += $lineHeight;
        }
    }
}
