<?php

declare(strict_types=1);

namespace Exora\Pdf\Blocks;

use Exora\Pdf\Engine\Flow;
use Exora\Pdf\Engine\Font;

/**
 * "Label   value" lines, such as a document's number and date.
 *
 * @internal
 */
final class InfoBlock implements Block
{
    /**
     * @param array<string, string> $items
     */
    public function __construct(private readonly array $items, private readonly string $align = 'left')
    {
    }

    public function draw(Flow $flow): void
    {
        $theme = $flow->theme;
        $size = $theme->size;
        $font = Font::of($theme->font);
        $bold = Font::of($theme->font, true);
        $lineHeight = $size * $theme->lineHeight;
        $space = $flow->mm(4);
        [$labels, $values] = [0.0, 0.0];

        foreach ($this->items as $label => $value) {
            $labels = max($labels, $font->width(Font::encode((string) $label), $size));
            $values = max($values, $bold->width(Font::encode($value), $size));
        }

        $labels = min($labels, $flow->width * 0.45) + 0.01;
        $values = min($values + 0.01, $flow->width - $labels - $space);
        $left = TextBlock::position($this->align, $flow->x, $flow->width, $labels + $space + $values);

        foreach ($this->items as $label => $value) {
            $names = $font->wrap(Font::encode((string) $label), $size, $labels);
            $texts = $bold->wrap(Font::encode($value), $size, $values);
            $rows = max(count($names), count($texts));
            $flow->need($rows * $lineHeight);

            for ($i = 0; $i < $rows; $i++) {
                $baseline = TextBlock::baseline($flow->y, $size, $lineHeight);
                $flow->page?->text($left, $baseline, $names[$i] ?? '', $font, $size, $theme->muted);
                $flow->page?->text($left + $labels + $space, $baseline, $texts[$i] ?? '', $bold, $size, $theme->text);
                $flow->y += $lineHeight;
            }
        }
    }
}
