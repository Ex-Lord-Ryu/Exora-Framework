<?php

declare(strict_types=1);

namespace Exora\Pdf\Blocks;

use Exora\Pdf\Engine\Flow;
use Exora\Pdf\Engine\Font;

/**
 * @internal
 */
final class TextBlock implements Block
{
    /**
     * @param ?float $size points, the theme's size when null
     * @param float  $keep lines of what follows that must be on the same page
     */
    public function __construct(
        private readonly string $text,
        private readonly ?float $size = null,
        private readonly bool $bold = false,
        private readonly bool $italic = false,
        private readonly ?string $color = null,
        private readonly string $align = 'left',
        private readonly float $keep = 0,
    ) {
    }

    public function draw(Flow $flow): void
    {
        $theme = $flow->theme;
        $size = $this->size ?? $theme->size;
        $font = Font::of($theme->font, $this->bold, $this->italic);
        $lineHeight = $size * $theme->lineHeight;
        $lines = $font->wrap(Font::encode($this->text), $size, $flow->width);

        if ($this->keep > 0) {
            $flow->need((count($lines) + $this->keep) * $lineHeight);
        }

        foreach ($lines as $line) {
            $flow->need($lineHeight);
            $flow->page?->text(
                self::position($this->align, $flow->x, $flow->width, $font->width($line, $size)),
                self::baseline($flow->y, $size, $lineHeight),
                $line,
                $font,
                $size,
                $this->color ?? $theme->text,
            );
            $flow->y += $lineHeight;
        }
    }

    public static function position(string $align, float $x, float $width, float $textWidth): float
    {
        return match ($align) {
            'right' => $x + $width - $textWidth,
            'center' => $x + ($width - $textWidth) / 2,
            default => $x,
        };
    }

    /**
     * Where the baseline goes so the text sits in the middle of its line.
     */
    public static function baseline(float $top, float $size, float $lineHeight): float
    {
        return $top + ($lineHeight - $size) / 2 + $size * 0.8;
    }
}
