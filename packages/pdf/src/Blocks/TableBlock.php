<?php

declare(strict_types=1);

namespace Exora\Pdf\Blocks;

use Exora\Pdf\Column;
use Exora\Pdf\Engine\Flow;
use Exora\Pdf\Engine\Font;

/**
 * Rows and columns. The header repeats on every page and a row moves to the
 * next page whole, unless it is taller than a page.
 *
 * @internal
 */
final class TableBlock implements Block
{
    /**
     * @param list<list<string>> $rows    encoded cell texts
     * @param list<Column>       $columns
     * @param array<int, string> $kinds   row number => "group" (one text across
     *                                    the table) or "sum"
     */
    public function __construct(private readonly array $rows, private readonly array $columns, private readonly array $kinds = [])
    {
    }

    public function draw(Flow $flow): void
    {
        $theme = $flow->theme;
        $size = $theme->size;
        $font = Font::of($theme->font);
        $bold = Font::of($theme->font, true);
        $padding = $flow->mm($theme->cellPadding);
        $lineHeight = $size * $theme->lineHeight;
        $widths = $this->widths($flow, $font, $bold, $padding);

        $head = [];

        foreach ($this->columns as $i => $column) {
            $head[$i] = $bold->wrap(Font::encode($column->label), $size, $widths[$i] - 2 * $padding);
        }

        $headHeight = max(1, ...array_map('count', $head)) * $lineHeight + 2 * $padding;
        $header = function () use ($flow, $head, $headHeight, $widths, $bold, $padding, $lineHeight): void {
            $this->fillRow($flow, $widths, $headHeight, $flow->theme->headFill);
            $this->write($flow, $head, $widths, $bold, $flow->theme->headText, $padding, $lineHeight);
            $this->rules($flow, $widths, $headHeight, true);
            $flow->y += $headHeight;
        };

        // The header never sits alone at the bottom of a page.
        $flow->need($headHeight + $lineHeight + 2 * $padding);
        $header();

        foreach ($this->rows as $number => $row) {
            $kind = $this->kinds[$number] ?? '';
            $face = $kind === '' ? $font : $bold;
            $cells = [];

            foreach ($this->columns as $i => $column) {
                $cells[$i] = match (true) {
                    $kind !== 'group' => $face->wrap($row[$i], $size, $widths[$i] - 2 * $padding),
                    $i === 0 => $face->wrap($row[0], $size, array_sum($widths) - 2 * $padding),
                    default => [],
                };
            }

            $lines = max(1, ...array_map('count', $cells));

            while ($lines > 0) {
                $height = $lines * $lineHeight + 2 * $padding;
                $fits = $lines;

                if ($height > $flow->remaining() + 0.01) {
                    $room = (int) floor(($flow->remaining() - 2 * $padding) / $lineHeight);

                    // A row that would fit on an empty page moves there whole.
                    if ($height <= $flow->pageRoom() - $headHeight || $room < 1) {
                        $flow->newPage();
                        $header();
                        $room = (int) floor(($flow->remaining() - 2 * $padding) / $lineHeight);
                    }

                    $fits = max(1, min($lines, $room));
                }

                $part = array_map(static fn (array $cell): array => array_slice($cell, 0, $fits), $cells);
                $partHeight = $fits * $lineHeight + 2 * $padding;

                if ($theme->stripe !== '' && $number % 2 === 1) {
                    $this->fillRow($flow, $widths, $partHeight, $theme->stripe);
                }

                $this->write($flow, $part, $widths, $face, $theme->text, $padding, $lineHeight, $kind === 'group');
                $this->rules($flow, $widths, $partHeight, false);
                $flow->y += $partHeight;

                $cells = array_map(static fn (array $cell): array => array_slice($cell, $fits), $cells);
                $lines -= $fits;
            }
        }
    }

    /**
     * Fixed widths first; the other columns share the rest by what is in them,
     * never narrower than their longest word when that can be helped.
     *
     * @return list<float>
     */
    private function widths(Flow $flow, Font $font, Font $bold, float $padding): array
    {
        $size = $flow->theme->size;
        [$fixed, $wanted, $least] = [[], [], []];

        foreach ($this->columns as $i => $column) {
            $width = $column->fixedWidth();

            if ($width !== null) {
                $fixed[$i] = is_string($width) && str_ends_with($width, '%')
                    ? $flow->width * (float) $width / 100
                    : $flow->mm((float) $width);

                continue;
            }

            [$natural, $word] = [0.0, 0.0];
            $texts = [[$bold, Font::encode($column->label)]];

            foreach ($this->rows as $number => $row) {
                if (($this->kinds[$number] ?? '') !== 'group') {
                    $texts[] = [isset($this->kinds[$number]) ? $bold : $font, $row[$i]];
                }
            }

            foreach ($texts as [$face, $text]) {
                foreach (explode("\n", $text) as $line) {
                    $natural = max($natural, $face->width($line, $size));
                }

                foreach (preg_split('/[ \n]/', $text) ?: [] as $part) {
                    $word = max($word, $face->width($part, $size));
                }
            }

            $wanted[$i] = $natural + 2 * $padding + 0.5;
            $least[$i] = min($word, $flow->width / 2) + 2 * $padding + 0.5;
        }

        $room = max(0.0, $flow->width - array_sum($fixed));
        $total = array_sum($wanted);
        $minimum = array_sum($least);
        $widths = [];

        foreach ($this->columns as $i => $column) {
            $widths[] = match (true) {
                isset($fixed[$i]) => $fixed[$i],
                // Room to spare goes to text columns when there are any.
                $total <= $room => $wanted[$i] + ($room - $total) * $this->growth($i, $wanted),
                $minimum <= $room => $least[$i] + ($room - $minimum) * ($wanted[$i] - $least[$i]) / max(0.01, $total - $minimum),
                default => $room * $least[$i] / $minimum,
            };
        }

        return $widths;
    }

    /**
     * @param array<int, float> $wanted
     */
    private function growth(int $index, array $wanted): float
    {
        $growing = array_filter($wanted, fn (int $i): bool => $this->columns[$i]->alignment() === 'left', ARRAY_FILTER_USE_KEY) ?: $wanted;

        return isset($growing[$index]) ? $growing[$index] / array_sum($growing) : 0.0;
    }

    /**
     * @param list<float> $widths
     */
    private function fillRow(Flow $flow, array $widths, float $height, string $color): void
    {
        $flow->page?->fill($flow->x, $flow->y, array_sum($widths), $height, $color);
    }

    /**
     * @param array<int, list<string>> $cells
     * @param list<float>              $widths
     */
    private function write(Flow $flow, array $cells, array $widths, Font $font, string $color, float $padding, float $lineHeight, bool $spanning = false): void
    {
        $x = $flow->x;
        $size = $flow->theme->size;

        foreach ($this->columns as $i => $column) {
            foreach ($cells[$i] as $n => $line) {
                $flow->page?->text(
                    $spanning ? $x + $padding : TextBlock::position($column->alignment(), $x + $padding, $widths[$i] - 2 * $padding, $font->width($line, $size)),
                    TextBlock::baseline($flow->y + $padding + $n * $lineHeight, $size, $lineHeight),
                    $line,
                    $font,
                    $size,
                    $color,
                );
            }

            $x += $widths[$i];
        }
    }

    /**
     * @param list<float> $widths
     */
    private function rules(Flow $flow, array $widths, float $height, bool $header): void
    {
        $theme = $flow->theme;
        $page = $flow->page;

        if ($page === null || $theme->borders === 'none') {
            return;
        }

        [$left, $right, $top, $bottom] = [$flow->x, $flow->x + array_sum($widths), $flow->y, $flow->y + $height];
        $page->line($left, $bottom, $right, $bottom, $theme->border);

        if ($theme->borders !== 'grid') {
            return;
        }

        if ($header) {
            $page->line($left, $top, $right, $top, $theme->border);
        }

        $x = $left;
        $page->line($x, $top, $x, $bottom, $theme->border);

        foreach ($widths as $width) {
            $x += $width;
            $page->line($x, $top, $x, $bottom, $theme->border);
        }
    }
}
