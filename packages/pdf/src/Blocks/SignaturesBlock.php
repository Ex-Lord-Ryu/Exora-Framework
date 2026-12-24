<?php

declare(strict_types=1);

namespace Exora\Pdf\Blocks;

use Exora\Pdf\Engine\Flow;
use Exora\Pdf\Engine\Font;

/**
 * Places to sign, side by side: a role, room for the signature, and a name on
 * a line. Kept on one page.
 *
 * @internal
 */
final class SignaturesBlock implements Block
{
    /**
     * @param list<array{string, string}> $people role and name (may be empty;
     *                                            "\n" adds a line, as for a position)
     */
    public function __construct(private readonly array $people, private readonly string $align = 'right')
    {
    }

    public function draw(Flow $flow): void
    {
        if ($this->people === []) {
            return;
        }

        $theme = $flow->theme;
        $size = $theme->size;
        $font = Font::of($theme->font);
        $bold = Font::of($theme->font, true);
        $lineHeight = $size * $theme->lineHeight;
        $room = $flow->mm(18);
        // One or two signatures keep to their side instead of stretching.
        $column = $flow->width / max(3, count($this->people));
        $used = $column * count($this->people);
        $start = TextBlock::position($this->align, $flow->x, $flow->width, $used);
        $margin = $column * 0.1;
        $width = $column - 2 * $margin;
        $extra = max(array_map(static fn (array $person): int => substr_count($person[1], "\n"), $this->people));
        $height = (2 + $extra) * $lineHeight + $room;
        $flow->need($height + $flow->mm(4));
        $flow->y += $flow->mm(4);

        foreach ($this->people as $i => [$role, $name]) {
            $x = $start + $i * $column + $margin;
            $this->centred($flow, $font, Font::encode($role), $x, $width, $flow->y, $theme->muted);
            $line = $flow->y + $lineHeight + $room;
            $flow->page?->line($x, $line, $x + $width, $line, $theme->muted);
            foreach (explode("\n", $name) as $n => $part) {
                $this->centred($flow, $n === 0 ? $bold : $font, Font::encode($part), $x, $width, $line + 1 + $n * $lineHeight, $theme->text);
            }
        }

        $flow->y += $height;
    }

    private function centred(Flow $flow, Font $font, string $text, float $x, float $width, float $top, string $color): void
    {
        $size = $flow->theme->size;
        $text = $font->wrap($text, $size, $width)[0];
        $flow->page?->text(
            TextBlock::position('center', $x, $width, $font->width($text, $size)),
            TextBlock::baseline($top, $size, $size * $flow->theme->lineHeight),
            $text,
            $font,
            $size,
            $color,
        );
    }
}
