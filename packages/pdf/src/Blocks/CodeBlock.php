<?php

declare(strict_types=1);

namespace Exora\Pdf\Blocks;

use Exora\Pdf\Engine\Code128;
use Exora\Pdf\Engine\Flow;
use Exora\Pdf\Engine\Font;
use Exora\Pdf\Engine\Qr;

/**
 * A QR code or a barcode, drawn as black rectangles with the white margin a
 * scanner needs.
 *
 * @internal
 */
final class CodeBlock implements Block
{
    /**
     * @param list<array{int, int, int, int}> $bars   x, y, width, height in units
     * @param float                          $width  millimetres
     * @param float                          $height millimetres
     */
    private function __construct(
        private readonly array $bars,
        private readonly int $across,
        private readonly int $down,
        private readonly float $width,
        private readonly float $height,
        private readonly string $align,
        private readonly string $caption = '',
    ) {
    }

    public static function qr(string $data, float $size, string $align): self
    {
        $matrix = Qr::matrix($data);
        $bars = [];

        foreach ($matrix as $y => $row) {
            // Neighbouring dark modules become one rectangle.
            $start = null;

            foreach ([...$row, false] as $x => $dark) {
                if ($dark) {
                    $start ??= $x;
                } elseif ($start !== null) {
                    $bars[] = [$start + 4, $y + 4, $x - $start, 1];
                    $start = null;
                }
            }
        }

        $units = count($matrix) + 8;

        return new self($bars, $units, $units, $size, $size, $align);
    }

    public static function barcode(string $text, float $height, ?float $width, string $align, bool $showText): self
    {
        $bars = [];
        $x = 10;

        foreach (Code128::widths($text) as $i => $modules) {
            if ($i % 2 === 0) {
                $bars[] = [$x, 0, $modules, 1];
            }

            $x += $modules;
        }

        // 0.33 mm a module scans well from paper.
        return new self($bars, $x + 10, 1, $width ?? ($x + 10) * 0.33, $height, $align, $showText ? $text : '');
    }

    public function draw(Flow $flow): void
    {
        $theme = $flow->theme;
        $width = min($flow->mm($this->width), $flow->width);
        $scaleX = $width / $this->across;
        // A QR code stays square when the room is narrower than asked.
        $scaleY = $this->down > 1 ? $scaleX : $flow->mm($this->height) / $this->down;
        $height = $this->down * $scaleY;
        $lineHeight = $this->caption === '' ? 0 : $theme->size * $theme->lineHeight;
        $flow->need($height + $lineHeight);
        $left = TextBlock::position($this->align, $flow->x, $flow->width, $width);

        foreach ($this->bars as [$x, $y, $across, $down]) {
            $flow->page?->fill($left + $x * $scaleX, $flow->y + $y * $scaleY, $across * $scaleX, $down * $scaleY, '#000000');
        }

        $flow->y += $height;

        if ($this->caption !== '') {
            $font = Font::of($theme->font);
            $text = Font::encode($this->caption);
            $flow->page?->text(
                TextBlock::position('center', $left, $width, $font->width($text, $theme->size)),
                TextBlock::baseline($flow->y, $theme->size, $lineHeight),
                $text,
                $font,
                $theme->size,
                $theme->text,
            );
            $flow->y += $lineHeight;
        }
    }
}
