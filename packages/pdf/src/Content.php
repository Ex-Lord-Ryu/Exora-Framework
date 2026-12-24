<?php

declare(strict_types=1);

namespace Exora\Pdf;

use Exora\Pdf\Blocks\Block;
use Exora\Pdf\Blocks\ColumnsBlock;
use Exora\Pdf\Blocks\ImageBlock;
use Exora\Pdf\Blocks\InfoBlock;
use Exora\Pdf\Blocks\LineBlock;
use Exora\Pdf\Blocks\PageBreakBlock;
use Exora\Pdf\Blocks\SpaceBlock;
use Exora\Pdf\Blocks\TableBlock;
use Exora\Pdf\Blocks\TextBlock;
use Exora\Pdf\Engine\Flow;
use Exora\Pdf\Engine\Font;
use Exora\Pdf\Engine\Picture;

/**
 * What goes into a document or one of its columns, added from top to bottom.
 * Colours and sizes left out come from the theme when the file is made.
 */
class Content
{
    /** @var list<\Closure(Theme): Block> */
    private array $blocks = [];

    /** Whether blocks are kept a little apart. */
    protected bool $spaced = true;

    /**
     * The document's name, large.
     */
    public function title(string $text, string $align = 'left'): static
    {
        return $this->add(static fn (Theme $theme): Block => new TextBlock($text, $theme->titleSize, bold: true, color: $theme->accent, align: $align, keep: 2));
    }

    public function heading(string $text, string $align = 'left'): static
    {
        return $this->add(static fn (Theme $theme): Block => new TextBlock($text, $theme->headingSize, bold: true, color: $theme->accent, align: $align, keep: 2));
    }

    /**
     * A paragraph; "\n" starts a new line.
     *
     * @param ?float  $size  points
     * @param ?string $color such as "#666666", or "muted" or "accent"
     * @param string  $align "left", "center", or "right"
     */
    public function text(
        string $text,
        ?float $size = null,
        bool $bold = false,
        bool $italic = false,
        ?string $color = null,
        string $align = 'left',
    ): static {
        return $this->add(static fn (Theme $theme): Block => new TextBlock($text, $size, $bold, $italic, match ($color) {
            'muted' => $theme->muted,
            'accent' => $theme->accent,
            default => $color,
        }, $align));
    }

    /**
     * Label and value pairs, such as ['Number' => 'INV-001'].
     *
     * @param array<string, scalar|\Stringable|null> $items
     */
    public function info(array $items, string $align = 'left'): static
    {
        $items = array_map(static fn (mixed $value): string => (string) $value, $items);

        return $this->add(static fn (): Block => new InfoBlock($items, $align));
    }

    /**
     * @param iterable<mixed>                $rows    arrays or objects, such as models
     * @param array<array-key, Column|string> $columns key => heading or Column;
     *                                                empty takes the keys of the first row
     */
    public function table(iterable $rows, array $columns = []): static
    {
        $rows = is_array($rows) ? array_values($rows) : iterator_to_array($rows, false);

        if ($columns === [] && $rows !== []) {
            foreach (array_keys(self::values($rows[0])) as $key) {
                $columns[$key] = is_int($key) ? '' : ucfirst(str_replace('_', ' ', $key));
            }
        }

        if ($columns === []) {
            return $this;
        }

        $keys = array_keys($columns);
        // Copies: changing a Column later must not change this table.
        $columns = array_values(array_map(
            static fn (Column|string $column): Column => is_string($column) ? Column::text($column) : clone $column,
            $columns,
        ));
        $cells = [];

        foreach ($rows as $row) {
            $values = self::values($row);
            $line = [];

            foreach ($keys as $i => $key) {
                // Model attributes are only reachable as properties.
                $value = array_key_exists($key, $values) ? $values[$key] : (is_object($row) ? ($row->{$key} ?? null) : null);
                $line[] = Font::encode($columns[$i]->render($value, $row));
            }

            $cells[] = $line;
        }

        return $this->add(static fn (): Block => new TableBlock($cells, $columns));
    }

    /**
     * A JPG, PNG, WebP, or GIF from a file path or its bytes. Sizes are in
     * millimetres; give one and the proportions are kept.
     */
    public function image(string $source, ?float $width = null, ?float $height = null, string $align = 'left'): static
    {
        $picture = Picture::load($source);

        return $this->add(static fn (): Block => new ImageBlock($picture, $width, $height, $align));
    }

    /**
     * Put content side by side:
     *
     *   ->columns([fn ($left) => $left->text('From'), fn ($right) => $right->text('To')])
     *
     * @param list<\Closure(Content): mixed> $columns
     * @param list<int|float>                $widths  relative, such as [2, 1]
     */
    public function columns(array $columns, array $widths = []): static
    {
        if ($columns === []) {
            return $this;
        }

        $contents = [];

        foreach ($columns as $build) {
            $content = new self();
            $build($content);
            $contents[] = $content;
        }

        $widths = array_map('floatval', $widths);

        return $this->add(static fn (): Block => new ColumnsBlock($contents, $widths));
    }

    /**
     * Empty space, in millimetres.
     */
    public function space(float $millimetres = 4): static
    {
        return $this->add(static fn (): Block => new SpaceBlock($millimetres));
    }

    /**
     * A horizontal rule.
     */
    public function line(?string $color = null, float $thickness = 0.6): static
    {
        return $this->add(static fn (): Block => new LineBlock($color, $thickness));
    }

    public function pageBreak(): static
    {
        return $this->add(static fn (): Block => new PageBreakBlock());
    }

    /**
     * @internal
     */
    public function drawOn(Flow $flow): void
    {
        $previous = false;

        foreach ($this->blocks as $make) {
            $block = $make($flow->theme);
            // Blocks that show something are kept a little apart.
            $spaced = !$block instanceof SpaceBlock && !$block instanceof PageBreakBlock;

            if ($this->spaced && $spaced && $previous && !$flow->atStart()) {
                (new SpaceBlock($flow->theme->gap))->draw($flow);
            }

            $block->draw($flow);
            $previous = $spaced;
        }
    }

    /**
     * @param \Closure(Theme): Block $block
     */
    protected function add(\Closure $block): static
    {
        $this->blocks[] = $block;

        return $this;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function values(mixed $row): array
    {
        return match (true) {
            is_array($row) => $row,
            is_object($row) && method_exists($row, 'toArray') => (array) $row->toArray(),
            is_object($row) => get_object_vars($row),
            default => [$row],
        };
    }
}
