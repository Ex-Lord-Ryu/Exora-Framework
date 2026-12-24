<?php

declare(strict_types=1);

namespace Exora\Pdf;

use Exora\Pdf\Blocks\Block;
use Exora\Pdf\Blocks\CodeBlock;
use Exora\Pdf\Blocks\ColumnsBlock;
use Exora\Pdf\Blocks\GroupBlock;
use Exora\Pdf\Blocks\ImageBlock;
use Exora\Pdf\Blocks\InfoBlock;
use Exora\Pdf\Blocks\LineBlock;
use Exora\Pdf\Blocks\PageBreakBlock;
use Exora\Pdf\Blocks\RowBlock;
use Exora\Pdf\Blocks\SignaturesBlock;
use Exora\Pdf\Blocks\SpaceBlock;
use Exora\Pdf\Blocks\TableBlock;
use Exora\Pdf\Blocks\TextBlock;
use Exora\Pdf\Blocks\TotalsBlock;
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
     * @param ?string                         $groupBy key to group the rows by, each
     *                                                group under its own heading
     * @param list<string>                    $sum     keys added up, per group and in total
     */
    public function table(iterable $rows, array $columns = [], ?string $groupBy = null, array $sum = []): static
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
        $groups = [];

        foreach ($rows as $row) {
            $groups[$groupBy === null ? '' : Column::text('')->render(self::value($row, $groupBy), $row)][] = $row;
        }

        [$cells, $kinds, $totals] = [[], [], array_fill_keys($sum, 0.0)];
        $sumLine = static function (array $amounts, string $label) use ($keys, $columns): array {
            $line = [];
            $labelled = false;

            foreach ($keys as $i => $key) {
                if (array_key_exists($key, $amounts)) {
                    $line[] = Font::encode($columns[$i]->render($amounts[$key], null));

                    continue;
                }

                $line[] = $labelled ? '' : Font::encode($label);
                $labelled = true;
            }

            return $line;
        };

        foreach ($groups as $name => $members) {
            $subtotals = array_fill_keys($sum, 0.0);

            if ($groupBy !== null) {
                $kinds[count($cells)] = 'group';
                $cells[] = array_replace(array_fill(0, count($keys), ''), [Font::encode((string) $name)]);
            }

            foreach ($members as $row) {
                $line = [];

                foreach ($keys as $i => $key) {
                    $line[] = Font::encode($columns[$i]->render(self::value($row, $key), $row));
                }

                foreach ($sum as $key) {
                    $value = self::value($row, $key);
                    $subtotals[$key] += is_numeric($value) ? (float) $value : 0.0;
                    $totals[$key] += is_numeric($value) ? (float) $value : 0.0;
                }

                $cells[] = $line;
            }

            if ($groupBy !== null && $sum !== []) {
                $kinds[count($cells)] = 'sum';
                $cells[] = $sumLine($subtotals, Wording::get('Subtotal'));
            }
        }

        if ($sum !== [] && $rows !== []) {
            $kinds[count($cells)] = 'sum';
            $cells[] = $sumLine($totals, Wording::get('Total'));
        }

        return $this->add(static fn (): Block => new TableBlock($cells, $columns, $kinds));
    }

    /**
     * Sums at the right, such as ['Subtotal' => 100000, 'Total' => 111000].
     * Numbers become money; the last line stands out.
     *
     * @param array<string, scalar|\Stringable|null> $lines
     */
    public function totals(array $lines, string $currency = 'IDR'): static
    {
        $lines = array_map(
            static fn (mixed $value): string => is_numeric($value) ? Format::money($value, $currency) : (string) $value,
            $lines,
        );

        return $lines === [] ? $this : $this->add(static fn (): Block => new TotalsBlock($lines));
    }

    /**
     * Places to sign: ['Prepared by', 'Received by'], or role => name.
     *
     * @param array<array-key, string> $people
     * @param string                   $align  "left", "center", or "right"
     */
    public function signatures(array $people, string $align = 'right'): static
    {
        $list = [];

        foreach ($people as $role => $name) {
            $list[] = is_int($role) ? [$name, ''] : [$role, $name];
        }

        return $this->add(static fn (): Block => new SignaturesBlock($list, $align));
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
     * Text at the left, a value at the right: "Total ...... Rp 50.000".
     *
     * @param ?float $size   points
     * @param float  $indent millimetres before the left text
     * @param bool   $rule   a line above
     */
    public function row(string $left, string $right = '', bool $bold = false, ?float $size = null, float $indent = 0, bool $rule = false): static
    {
        return $this->add(static fn (): Block => new RowBlock($left, $right, $bold, $size, $indent, $rule));
    }

    /**
     * A QR code, with its white margin.
     *
     * @param float $size width in millimetres
     */
    public function qr(string $data, float $size = 30, string $align = 'left'): static
    {
        $block = CodeBlock::qr($data, $size, $align);

        return $this->add(static fn (): Block => $block);
    }

    /**
     * A Code 128 barcode of printable ASCII.
     *
     * @param float  $height millimetres
     * @param ?float $width  millimetres; from the length of the text when null
     */
    public function barcode(string $text, float $height = 12, ?float $width = null, string $align = 'left', bool $showText = true): static
    {
        $block = CodeBlock::barcode($text, $height, $width, $align, $showText);

        return $this->add(static fn (): Block => $block);
    }

    /**
     * Keep lines close together, such as a name and an address.
     *
     * @param \Closure(Content): mixed $build
     */
    public function group(\Closure $build): static
    {
        $content = new self();
        $content->spaced = false;
        $build($content);

        return $this->add(static fn (): Block => new GroupBlock($content));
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
    public function line(?string $color = null, float $thickness = 0.6, bool $dashed = false): static
    {
        return $this->add(static fn (): Block => new LineBlock($color, $thickness, $dashed));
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

    private static function value(mixed $row, int|string $key): mixed
    {
        $values = self::values($row);

        if (array_key_exists($key, $values)) {
            return $values[$key];
        }

        // Model attributes may only be reachable as properties.
        return is_object($row) ? ($row->{$key} ?? null) : null;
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
