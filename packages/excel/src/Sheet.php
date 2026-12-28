<?php

declare(strict_types=1);

namespace Exora\Excel;

use DateTimeInterface;
use Exora\Core\Application;
use Exora\Core\Support\Locale;

/**
 * One sheet of a Workbook: its data, its settings, and how it becomes XML.
 *
 * @internal
 */
final class Sheet
{
    private const MAX_ROWS = 1048576;

    /** @var list<string> */
    public array $title = [];

    public bool $freeze = false;

    public bool $filter = false;

    /** @var array<string, string> column key => "sum", "average", "count", "min", or "max" */
    public array $totals = [];

    /** @var list<array{key: string, operator: string, value: mixed, second: mixed, fill: string, color: string}> */
    public array $highlights = [];

    /** @var array<string, list<string>> */
    public array $dropdowns = [];

    /** @var array<string, array{float, float}> */
    public array $limits = [];

    /** @var list<string> */
    public array $merges = [];

    public bool $landscape = false;

    public string $paper = 'A4';

    public bool $fitToWidth = false;

    public ?float $rowHeight = null;

    /** A column key, or fn (mixed $row): string. */
    public string|\Closure|null $groupBy = null;

    public string|\Closure|null $splitBy = null;

    /** @var list<Pivot> */
    public array $pivots = [];

    /** @var list<int|string> set while writing: the columns' keys */
    public array $keys = [];

    /** @var list<string> */
    public array $labels = [];

    /** @var array<int, array<string, int|float|string|bool|\DateTimeImmutable|null>> column => distinct values a pivot needs */
    public array $items = [];

    /** @var list<int> */
    public array $formats = [];

    public int $lastRow = 0;

    /** Set while writing: the header row's number. */
    public int $headerRow = 0;

    /** @var list<array{int, int}> first and last row of each run of data */
    private array $blocks = [];

    /**
     * @param iterable<mixed>                 $rows
     * @param array<array-key, Column|string> $columns
     */
    public function __construct(
        public string $name,
        private iterable $rows,
        private array $columns,
    ) {
    }

    /**
     * One sheet for each value of "splitBy", with the same settings. Rows are
     * read into memory to sort them out.
     *
     * @return list<array{string, self}> the value, and its sheet
     */
    public function split(): array
    {
        if ($this->splitBy === null) {
            return [];
        }

        // Kept, so a workbook can be saved twice even from a generator.
        $this->rows = is_array($this->rows) ? $this->rows : iterator_to_array($this->rows, false);
        $parts = [];

        foreach ($this->group($this->splitBy) as $value => $rows) {
            $part = clone $this;
            $part->rows = $rows;
            $part->splitBy = null;

            if ($part->title !== []) {
                $part->title[] = (string) $value;
            }

            $parts[] = [(string) $value, $part];
        }

        return $parts;
    }

    /**
     * Rows by their value of $by, in the order the values first appear.
     *
     * @return array<array-key, list<mixed>>
     */
    private function group(string|\Closure $by): array
    {
        $groups = [];

        foreach ($this->rows as $row) {
            if ($by instanceof \Closure) {
                $value = $by($row);
            } else {
                $values = self::values($row);

                if (!array_key_exists($by, $values) && !(is_object($row) && isset($row->{$by}))) {
                    // A missing value is fine; a misspelled key is not.
                    if ($groups === [] && !(is_object($row) && property_exists($row, $by))) {
                        throw new ExcelException("Sheet \"{$this->name}\" has no data \"{$by}\" to group by.");
                    }
                }

                $value = $values[$by] ?? (is_object($row) ? ($row->{$by} ?? null) : null);
            }

            $value = $value instanceof \BackedEnum ? $value->value : $value;
            $name = match (true) {
                $value instanceof DateTimeInterface => $value->format('d-m-Y'),
                is_scalar($value) || $value instanceof \Stringable => trim((string) $value),
                default => '',
            };
            $groups[$name === '' ? '-' : $name][] = $row;
        }

        return $groups;
    }

    /**
     * Write the worksheet XML to a file, row by row.
     */
    public function write(string $path, Styles $styles, Theme $theme): void
    {
        $data = tmpfile();

        if ($data === false) {
            throw new ExcelException('Unable to create a temporary file.');
        }

        [$keys, $columns] = [[], []];
        /** @var array<int, int> $widths */
        $widths = [];
        /** @var array<int, array{float, int, float, float}> $figures sum, count, min, max */
        $figures = [];
        $number = 0;
        $written = 0;
        $body = [];
        /** @var array<int, true> $calculated columns holding formulas */
        $calculated = [];

        $prepare = function (array $first) use (&$keys, &$columns, &$widths, &$body, &$number, $data, $styles, $theme): void {
            $definition = $this->columns;

            if ($definition === []) {
                foreach (array_keys($first) as $key) {
                    $definition[$key] = is_int($key) ? Locale::choose('Kolom', 'Column') . ' ' . ($key + 1) : ucfirst(str_replace('_', ' ', $key));
                }
            }

            $keys = array_keys($definition);
            $columns = array_values(array_map(
                static fn (Column|string $column): Column => is_string($column) ? Column::auto($column) : $column,
                $definition,
            ));

            foreach ($this->title as $i => $line) {
                $style = $styles->cell($i === 0 ? ['bold' => true, 'size' => $theme->titleSize] : []);
                $this->row($data, ++$number, [self::cell('A' . $number, $line, $style)]);
            }

            if ($this->title !== []) {
                $this->row($data, ++$number, []);
            }

            $this->headerRow = ++$number;
            $cells = [];

            foreach ($columns as $i => $column) {
                $style = $column->style();
                $head = $styles->cell([
                    'bold' => true, 'fill' => $theme->headFill, 'color' => $theme->headText,
                    'align' => $style['align'] ?? (in_array($column->type(), ['number', 'date'], true) ? ($this->filter ? 'center' : 'right') : null),
                    'border' => $theme->borders === 'grid' ? 'all' : ($theme->borders === 'lines' ? 'bottom' : 'none'),
                ]);
                $cells[] = self::cell(self::letters($i) . $number, $column->label, $head);
                // Room for the filter's button.
                $widths[$i] = mb_strlen($column->label, 'UTF-8') + ($this->filter ? 3 : 0);
                $body[$i] = $style + ['border' => $theme->borders === 'grid' ? 'all' : ($theme->borders === 'lines' ? 'bottom' : 'none')];
            }

            $this->row($data, $number, $cells);
        };

        // Without grouping, rows stream straight through.
        $groups = $this->groupBy === null ? ['' => $this->rows] : $this->group($this->groupBy);
        /** @var list<string> $banners rows holding a group's name */
        $banners = [];
        $this->blocks = [];
        $this->items = [];

        if ($this->pivots !== [] && ($this->groupBy !== null || $this->splitBy !== null)) {
            throw new ExcelException('A pivot table needs a plain table: leave out groupBy() and splitSheets() on this sheet.');
        }

        foreach ($groups as $name => $rows) {
            $subtotals = [];
            $inGroup = 0;
            $start = 0;

            foreach ($rows as $row) {
                $values = self::values($row);

                if ($keys === []) {
                    $prepare($values);
                }

                if ($inGroup === 0) {
                    if ($this->groupBy !== null) {
                        $banner = $styles->cell(['bold' => true, 'fill' => $theme->headFill, 'color' => $theme->headText]);
                        $this->row($data, ++$number, [self::cell('A' . $number, (string) $name, $banner)]);
                        $banners[] = (string) $number;
                    }

                    $start = $number + 1;
                }

                if (++$number > self::MAX_ROWS - 3) {
                    throw new ExcelException('A sheet holds at most ' . self::MAX_ROWS . ' rows.');
                }

                $striped = $theme->stripe !== '' && $inGroup % 2 === 1;
                $cells = [];

                foreach ($keys as $i => $key) {
                    $column = $columns[$i];
                    $value = array_key_exists($key, $values) ? $values[$key] : (is_object($row) ? ($row->{$key} ?? null) : null);
                    // DECIMAL columns arrive as text; a total of text is 0.
                    if (isset($this->totals[$key]) && $this->totals[$key] !== 'count' && $column->type() !== 'text'
                        && is_string($value) && is_numeric($value)) {
                        $value += 0;
                    }

                    [$value, $length] = self::convert($value, $column);
                    $style = $body[$i];

                    if ($striped && $style['fill'] === '') {
                        $style['fill'] = $theme->stripe;
                    }

                    if ($this->pivots !== [] && $this->isAxis($key)) {
                        $this->remember($i, $value, $column);
                    }

                    // A date in an "auto" column still needs to look like one.
                    if ($value instanceof DateTimeInterface) {
                        $style['format'] = 'dd-mm-yyyy';
                        $value = self::serial($value);
                    }

                    if ($value instanceof Formula) {
                        // Its result is only known to the spreadsheet: leave room.
                        $calculated[$i] = true;
                        $length = 14;
                    }

                    $widths[$i] = max($widths[$i], $length);

                    if (isset($this->totals[$key]) && (is_int($value) || is_float($value))) {
                        $figures[$i] = self::tally($figures[$i] ?? null, $value);
                        $subtotals[$i] = self::tally($subtotals[$i] ?? null, $value);
                    }

                    $cells[] = self::cell(self::letters($i) . $number, $value, $styles->cell($style));
                }

                $this->row($data, $number, $cells, $this->groupBy !== null);
                $inGroup++;
                $written++;
            }

            if ($inGroup === 0) {
                continue;
            }

            $this->blocks[] = [$start, $number];

            if ($this->groupBy !== null && $this->totals !== []) {
                $number++;
                $this->totalRow($data, $number, 'Subtotal', $keys, $columns, $body, $styles, $subtotals, $calculated, $widths, $start, $number - 1);
            }
        }

        if ($keys === []) {
            // No rows at all: the columns still make a header.
            $prepare([]);
        }

        $first = $this->headerRow + 1;
        $last = max($first, $number);
        $this->checkKeys($keys);
        [$this->keys, $this->lastRow] = [$keys, $number];
        $this->labels = array_map(static fn (Column $column): string => $column->label, $columns);
        $this->formats = array_map(static fn (Column $column): int => $styles->format($column->style()['format']), $columns);

        if ($this->pivots !== []) {
            if ($written === 0) {
                throw new ExcelException("Sheet \"{$this->name}\" has no rows to make a pivot table from.");
            }

            // A pivot table names its fields after the headings.
            $names = array_map(static fn (string $label): string => mb_strtolower($label, 'UTF-8'), $this->labels);

            if (in_array('', $names, true) || count(array_unique($names)) !== count($names)) {
                throw new ExcelException("For a pivot table every column of \"{$this->name}\" needs its own heading.");
            }
        }

        if ($this->totals !== [] && $keys !== []) {
            $number++;
            $this->totalRow($data, $number, 'Total', $keys, $columns, $body, $styles, $figures, $calculated, $widths, $written > 0 ? $first : 0, $last);
        }

        $this->assemble($path, $data, $styles, $keys, $columns, $widths, $first, $last, $banners);
        fclose($data);
    }

    /**
     * A row of figures the spreadsheet calculates over rows $from to $to; 0 for
     * no rows. SUBTOTAL, used when grouping, skips other subtotals.
     *
     * @param resource                                       $data
     * @param list<int|string>                               $keys
     * @param list<Column>                                   $columns
     * @param array<int, array<string, mixed>>               $body
     * @param array<int, array{float, int, float, float}>    $figures
     * @param array<int, true>                               $calculated
     * @param array<int, int>                                $widths
     */
    private function totalRow($data, int $number, string $label, array $keys, array $columns, array $body, Styles $styles, array $figures, array $calculated, array &$widths, int $from, int $to): void
    {
        $cells = [];
        $labelled = false;
        $label = Application::getInstance() !== null ? __($label) : $label;

        foreach ($keys as $i => $key) {
            /** @var array{format?: string, align?: ?string, wrap?: bool, bold?: bool, italic?: bool, color?: string, fill?: string, border?: string} $style */
            $style = ['bold' => true, 'border' => 'top'] + $body[$i];
            $letter = self::letters($i);

            if (!isset($this->totals[$key])) {
                $cells[] = self::cell($letter . $number, $labelled ? null : $label, $styles->cell($style));
                $labelled = true;

                continue;
            }

            $function = $this->totals[$key];
            [$sum, $count, $min, $max] = $figures[$i] ?? [0.0, 0, null, null];
            $result = match ($function) {
                'sum' => $sum,
                'count' => $count,
                'average' => $count > 0 ? $sum / $count : null,
                'min' => $min,
                default => $max,
            };
            [$name, $code] = ['sum' => ['SUM', 9], 'average' => ['AVERAGE', 1], 'count' => ['COUNT', 2], 'min' => ['MIN', 5], 'max' => ['MAX', 4]][$function];
            $range = "{$letter}{$from}:{$letter}{$to}";
            $formula = match (true) {
                $from === 0 => '0',
                $this->groupBy !== null => "SUBTOTAL({$code},{$range})",
                default => "{$name}({$range})",
            };
            // A total over formulas cannot be stored in advance.
            $result = isset($calculated[$i]) ? null : $result;
            $cells[] = self::formulaCell($letter . $number, $formula, $result, $styles->cell($style));
            $widths[$i] = max($widths[$i], self::length($result, $columns[$i]));
        }

        $this->row($data, $number, $cells);
    }

    /**
     * @param ?array{float, int, float, float} $figure sum, count, min, max
     *
     * @return array{float, int, float, float}
     */
    private static function tally(?array $figure, int|float $value): array
    {
        return $figure === null
            ? [(float) $value, 1, (float) $value, (float) $value]
            : [$figure[0] + $value, $figure[1] + 1, min($figure[2], (float) $value), max($figure[3], (float) $value)];
    }

    /**
     * @param resource         $data
     * @param list<int|string> $keys
     * @param list<Column>     $columns
     * @param array<int, int>  $widths
     * @param list<string>     $banners
     */
    private function assemble(string $path, $data, Styles $styles, array $keys, array $columns, array $widths, int $first, int $last, array $banners): void
    {
        $file = fopen($path, 'wb');

        if ($file === false) {
            throw new ExcelException("Unable to write [{$path}].");
        }

        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . ($this->fitToWidth ? '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>' : '')
            . '<sheetViews><sheetView workbookViewId="0">';

        if ($this->freeze && $keys !== []) {
            $head .= '<pane ySplit="' . $this->headerRow . '" topLeftCell="A' . ($this->headerRow + 1) . '" activePane="bottomLeft" state="frozen"/>';
        }

        $head .= '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"'
            . ($this->groupBy !== null ? ' outlineLevelRow="1"' : '') . '/>';

        if ($columns !== []) {
            $head .= '<cols>';

            foreach ($columns as $i => $column) {
                $width = $column->fixedWidth() ?? min(50, max(8, $widths[$i] + 3));
                $head .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $width . '" customWidth="1"/>';
            }

            $head .= '</cols>';
        }

        fwrite($file, $head . '<sheetData>');
        rewind($data);
        stream_copy_to_stream($data, $file);
        $tail = '</sheetData>';

        if ($this->filter && $keys !== []) {
            $tail .= '<autoFilter ref="A' . $this->headerRow . ':' . self::letters(count($keys) - 1) . $last . '"/>';
        }

        $merges = $this->merges;

        if (count($keys) > 1) {
            foreach ([...array_map(static fn (int $i): string => (string) ($i + 1), array_keys($this->title)), ...$banners] as $row) {
                $merges[] = 'A' . $row . ':' . self::letters(count($keys) - 1) . $row;
            }
        }

        if ($merges !== []) {
            $tail .= '<mergeCells count="' . count($merges) . '">'
                . implode('', array_map(static fn (string $range): string => '<mergeCell ref="' . $range . '"/>', $merges))
                . '</mergeCells>';
        }

        $blocks = $this->blocks ?: [[$first, $last]];
        $range = static function (string $key) use ($keys, $blocks): string {
            $letter = self::letters((int) array_search($key, $keys, true));

            return implode(' ', array_map(static fn (array $block): string => "{$letter}{$block[0]}:{$letter}{$block[1]}", $blocks));
        };

        foreach ($this->highlights as $priority => $rule) {
            $operator = ['<' => 'lessThan', '<=' => 'lessThanOrEqual', '>' => 'greaterThan', '>=' => 'greaterThanOrEqual', '=' => 'equal', '!=' => 'notEqual', 'between' => 'between'][$rule['operator']];
            $formula = static fn (mixed $value): string => '<formula>' . self::escape(
                is_int($value) || is_float($value) ? (string) $value : '"' . str_replace('"', '""', (string) (is_scalar($value) ? $value : '')) . '"',
            ) . '</formula>';
            $tail .= '<conditionalFormatting sqref="' . $range($rule['key']) . '"><cfRule type="cellIs" dxfId="'
                . $styles->difference($rule['fill'], $rule['color']) . '" priority="' . ($priority + 1) . '" operator="' . $operator . '">'
                . $formula($rule['value']) . ($rule['operator'] === 'between' ? $formula($rule['second']) : '') . '</cfRule></conditionalFormatting>';
        }

        $validations = [];

        foreach ($this->dropdowns as $key => $options) {
            $validations[] = '<dataValidation type="list" allowBlank="1" showErrorMessage="1" sqref="' . $range($key) . '">'
                . '<formula1>' . self::escape('"' . implode(',', $options) . '"') . '</formula1></dataValidation>';
        }

        foreach ($this->limits as $key => [$min, $max]) {
            $validations[] = '<dataValidation type="decimal" operator="between" allowBlank="1" showErrorMessage="1" sqref="' . $range($key) . '">'
                . '<formula1>' . $min . '</formula1><formula2>' . $max . '</formula2></dataValidation>';
        }

        if ($validations !== []) {
            $tail .= '<dataValidations count="' . count($validations) . '">' . implode('', $validations) . '</dataValidations>';
        }

        $papers = ['A3' => 8, 'A4' => 9, 'A5' => 11, 'LETTER' => 1, 'LEGAL' => 5, 'F4' => 14];
        $tail .= '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="' . ($papers[strtoupper($this->paper)] ?? 9) . '" orientation="' . ($this->landscape ? 'landscape' : 'portrait') . '"'
            . ($this->fitToWidth ? ' fitToWidth="1" fitToHeight="0"' : '') . '/>';

        // Codes kept as text are not a mistake to warn about.
        $kept = [];

        foreach ($columns as $i => $column) {
            if ($column->type() === 'text') {
                $kept[] = self::letters($i) . $first . ':' . self::letters($i) . $last;
            }
        }

        if ($kept !== []) {
            $tail .= '<ignoredErrors><ignoredError sqref="' . implode(' ', $kept) . '" numberStoredAsText="1"/></ignoredErrors>';
        }

        fwrite($file, $tail . '</worksheet>');
        fclose($file);
    }

    private function isAxis(int|string $key): bool
    {
        foreach ($this->pivots as $pivot) {
            if (in_array($key, $pivot->rows, true) || in_array($key, $pivot->columns, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Note a value of a pivot axis. Like Excel, "Kopi" and "kopi" are one.
     */
    private function remember(int $column, mixed $value, Column $definition): void
    {
        if ($value instanceof Formula) {
            throw new ExcelException("Column \"{$definition->label}\" holds formulas, so it cannot label a pivot table.");
        }

        // Dates reach here as Excel's day number.
        if ($definition->type() === 'date' && (is_int($value) || is_float($value))) {
            $value = (new \DateTimeImmutable('1899-12-30 00:00:00', new \DateTimeZone('UTC')))->modify('+' . (int) round($value * 86400) . ' seconds');
        } elseif ($value instanceof DateTimeInterface) {
            $value = new \DateTimeImmutable($value->format('Y-m-d H:i:s'));
        } elseif ($value !== null && !is_scalar($value)) {
            $value = Excel::text($value);
        } elseif (is_string($value)) {
            $value = Excel::text($value);
        }

        $id = match (true) {
            $value === null || $value === '' => 'blank',
            $value instanceof \DateTimeImmutable => 'd' . $value->format('Y-m-d H:i:s'),
            is_int($value) || is_float($value) => 'n' . $value,
            is_bool($value) => 'b' . (int) $value,
            default => 's' . mb_strtolower($value, 'UTF-8'),
        };

        if (!array_key_exists($id, $this->items[$column] ?? [])) {
            $this->items[$column][$id] = $id === 'blank' ? null : $value;

            if (count($this->items[$column]) > 10000) {
                throw new ExcelException("Column \"{$definition->label}\" has too many different values for a pivot table.");
            }
        }
    }

    /**
     * @param list<int|string> $keys
     */
    private function checkKeys(array $keys): void
    {
        $used = [
            ...array_merge([], ...array_map(static fn (Pivot $pivot): array => [...$pivot->rows, ...$pivot->columns, ...array_column($pivot->values, 0)], $this->pivots)),
            ...array_keys($this->totals),
            ...array_column($this->highlights, 'key'),
            ...array_keys($this->dropdowns),
            ...array_keys($this->limits),
        ];

        foreach ($used as $key) {
            if ($keys !== [] && !in_array($key, $keys, true)) {
                throw new ExcelException("Sheet \"{$this->name}\" has no column \"{$key}\".");
            }
        }
    }

    /**
     * @param resource     $data
     * @param list<string> $cells
     */
    private function row($data, int $number, array $cells, bool $detail = false): void
    {
        $height = $this->rowHeight !== null && $number >= max(1, $this->headerRow) ? ' ht="' . $this->rowHeight . '" customHeight="1"' : '';
        // Detail rows of a group can be folded away.
        $height .= $detail ? ' outlineLevel="1"' : '';
        fwrite($data, '<row r="' . $number . '"' . $height . '>' . implode('', $cells) . '</row>');
    }

    /**
     * A value as the column wants it, and the characters it takes to show.
     *
     * @return array{mixed, int}
     */
    private static function convert(mixed $value, Column $column): array
    {
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }

        if ($value === null || $value instanceof Formula) {
            return [$value, 0];
        }

        $type = $column->type();

        if ($type === 'number' && is_string($value) && is_numeric($value)) {
            $value += 0;
        }

        if ($type === 'date' && !$value instanceof DateTimeInterface && is_string($value)
            && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1 && strtotime($value) !== false) {
            $value = new \DateTimeImmutable($value);
        }

        if ($type === 'date' && $value instanceof DateTimeInterface) {
            return [self::serial($value), 16];
        }

        if ($type === 'text' && is_scalar($value)) {
            $value = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        }

        return [$value, $value instanceof DateTimeInterface ? 12 : self::length($value, $column)];
    }

    private static function length(mixed $value, Column $column): int
    {
        if (is_int($value) || is_float($value)) {
            $format = $column->style()['format'];
            $symbol = preg_match('/^"([^"]*)"/', $format, $match) === 1 ? mb_strlen($match[1], 'UTF-8') + 1 : 0;

            return strlen(number_format(str_ends_with($format, '%') ? $value * 100 : $value, str_contains($format, '.00') ? 2 : 0)) + $symbol;
        }

        if (!is_string($value) && !$value instanceof \Stringable) {
            return 0;
        }

        return max(array_map(static fn (string $line): int => mb_strlen($line, 'UTF-8'), explode("\n", (string) $value)));
    }

    /**
     * Excel counts days from 30 December 1899, in the value's own time zone.
     */
    private static function serial(DateTimeInterface $date): int|float
    {
        $days = (gmmktime(
            (int) $date->format('H'),
            (int) $date->format('i'),
            (int) $date->format('s'),
            (int) $date->format('n'),
            (int) $date->format('j'),
            (int) $date->format('Y'),
        ) / 86400) + 25569;

        return $days === floor($days) ? (int) $days : $days;
    }

    public static function cell(string $reference, mixed $value, int $style): string
    {
        $open = '<c r="' . $reference . '"' . ($style > 0 ? ' s="' . $style . '"' : '');

        if ($value === null) {
            return $open . '/>';
        }

        if ($value instanceof Formula) {
            $row = (string) preg_replace('/^[A-Z]+/', '', $reference);
            $expression = str_replace('{row}', $row, ltrim($value->expression, '='));

            return self::formulaCell($reference, $expression, null, $style);
        }

        if (is_bool($value)) {
            return $open . ' t="b"><v>' . (int) $value . '</v></c>';
        }

        if (is_int($value) || (is_float($value) && is_finite($value))) {
            return $open . '><v>' . $value . '</v></c>';
        }

        return $open . ' t="inlineStr"><is><t xml:space="preserve">' . self::escape(Excel::text($value)) . '</t></is></c>';
    }

    private static function formulaCell(string $reference, string $expression, int|float|null $result, int $style): string
    {
        return '<c r="' . $reference . '"' . ($style > 0 ? ' s="' . $style . '"' : '') . '><f>' . self::escape($expression) . '</f>'
            . ($result === null ? '' : '<v>' . $result . '</v>') . '</c>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * 0 => A, 25 => Z, 26 => AA.
     */
    public static function letters(int $index): string
    {
        $letters = '';

        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $letters = chr(65 + ($index - 1) % 26) . $letters;
        }

        return $letters;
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
