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
     * @param list<array{string, string}> $people role and name (may be empty)
     */
    public function __construct(private readonly array $people)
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
        $start = $flow->x + $flow->width - $column * count($this->people);
        $margin = $column * 0.1;
        $width = $column - 2 * $margin;
        $height = 2 * $lineHeight + $room;
        $flow->need($height + $flow->mm(4));
        $flow->y += $flow->mm(4);

        foreach ($this->people as $i => [$role, $name]) {
            $x = $start + $i * $column + $margin;
            $this->centred($flow, $font, Font::encode($role), $x, $width, $flow->y, $theme->muted);
            $line = $flow->y + $lineHeight + $room;
            $flow->page?->line($x, $line, $x + $width, $line, $theme->muted);
            $this->centred($flow, $bold, Font::encode($name), $x, $width, $line + 1, $theme->text);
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
