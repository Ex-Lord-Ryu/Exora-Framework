<?php

declare(strict_types=1);

namespace Exora\Pdf\Blocks;

use Exora\Pdf\Content;
use Exora\Pdf\Engine\Flow;
use Exora\Pdf\PdfException;

/**
 * Content side by side. The whole row stays on one page.
 *
 * @internal
 */
final class ColumnsBlock implements Block
{
    /**
     * @param list<Content> $columns
     * @param list<float>   $widths  relative, such as [2, 1]
     */
    public function __construct(private readonly array $columns, private readonly array $widths = [])
    {
    }

    public function draw(Flow $flow): void
    {
        $count = count($this->columns);
        $space = $flow->mm($flow->theme->gap) * 2;
        $shares = count($this->widths) === $count ? $this->widths : array_fill(0, $count, 1.0);
        $unit = ($flow->width - $space * ($count - 1)) / array_sum($shares);
        $widths = array_map(static fn (float $share): float => $share * $unit, $shares);
        $height = 0.0;

        foreach ($this->columns as $i => $column) {
            // Without a page this only measures.
            $measure = new Flow($flow->theme, 0, $widths[$i]);
            $column->drawOn($measure);
            $height = max($height, $measure->y);
        }

        // Inside another column there is no page end to watch.
        if (is_finite($flow->bottom)) {
            if ($height > $flow->pageRoom() + 0.01) {
                throw new PdfException('These columns are taller than a page. Split the content into several columns() calls.');
            }

            $flow->need($height);
        }

        $x = $flow->x;

        foreach ($this->columns as $i => $column) {
            $column->drawOn($flow->column($x, $widths[$i]));
            $x += $widths[$i] + $space;
        }

        $flow->y += $height;
    }
}
