<?php

declare(strict_types=1);

namespace Exora\Pdf\Engine;

use Exora\Pdf\Theme;

/**
 * Where the next block goes. Without a page it only measures: nothing is
 * drawn. Without a writer there are no new pages.
 *
 * @internal
 */
final class Flow
{
    /** Points in one millimetre. */
    public const MM = 72 / 25.4;

    public ?Page $page = null;

    public float $y = 0;

    /** Where content starts on the current page, below the letterhead. */
    private float $start = 0;

    /**
     * @param ?\Closure(self): void $onNewPage draws what every page begins with
     */
    public function __construct(
        public readonly Theme $theme,
        public float $x,
        public float $width,
        private readonly ?Writer $writer = null,
        private readonly float $top = 0,
        public readonly float $bottom = INF,
        private readonly ?\Closure $onNewPage = null,
    ) {
    }

    public function newPage(): void
    {
        if ($this->writer === null) {
            return;
        }

        $this->page = $this->writer->addPage();
        $this->y = $this->top;

        if ($this->onNewPage !== null) {
            ($this->onNewPage)($this);
        }

        $this->start = $this->y;
    }

    /**
     * Room left on this page.
     */
    public function remaining(): float
    {
        return $this->bottom - $this->y;
    }

    /**
     * Room on an empty page.
     */
    public function pageRoom(): float
    {
        return $this->bottom - $this->start;
    }

    public function atStart(): bool
    {
        return $this->y <= $this->start + 0.01;
    }

    /**
     * Go to a new page when $height does not fit on this one.
     */
    public function need(float $height): void
    {
        if ($height > $this->remaining() + 0.01 && !$this->atStart()) {
            $this->newPage();
        }
    }

    /**
     * A flow of its own inside this one, for a column.
     */
    public function column(float $x, float $width): self
    {
        $column = new self($this->theme, $x, $width);
        $column->page = $this->page;
        $column->y = $this->y;
        $column->start = $this->y;

        return $column;
    }

    public function mm(float $millimetres): float
    {
        return $millimetres * self::MM;
    }
}
