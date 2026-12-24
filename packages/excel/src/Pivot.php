<?php

declare(strict_types=1);

namespace Exora\Excel;

use Exora\Core\Support\Locale;

/**
 * A PivotTable over one sheet: the XML of its cache and of the table itself.
 * The spreadsheet program fills in the figures when it opens the file.
 *
 * @internal
 */
final class Pivot
{
    private const FUNCTIONS = [
        'sum' => ['Jumlah', 'Sum of'],
        'count' => ['Banyak', 'Count of'],
        'average' => ['Rata-rata', 'Average of'],
        'min' => ['Terkecil', 'Min of'],
        'max' => ['Terbesar', 'Max of'],
    ];

    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const OFFICE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** The name of the sheet holding the table. */
    public string $sheet = '';

    /**
     * @param list<string>                $rows    keys down the side
     * @param list<string>                $columns keys across the top
     * @param list<array{string, string}> $values  key and function
     */
    public function __construct(
        public readonly array $rows,
        public readonly array $columns,
        public readonly array $values,
        public readonly string $name,
    ) {
        if ($rows === [] || $values === []) {
            throw new ExcelException('A pivot table needs something for "rows" and something to add up.');
        }

        if (array_intersect($rows, $columns) !== [] || count(array_unique($rows)) !== count($rows) || count(array_unique($columns)) !== count($columns)) {
            throw new ExcelException('A pivot table can use a column for rows or columns only once.');
        }

        foreach ($values as [, $function]) {
            if (!isset(self::FUNCTIONS[$function])) {
                throw new ExcelException("Unknown pivot function [{$function}]. Use sum, count, average, min, or max.");
            }
        }
    }

    /**
     * Where the data is and what its columns hold.
     */
    public function cache(Sheet $source): string
    {
        $fields = '';

        foreach ($source->keys as $i => $key) {
            $items = in_array($key, [...$this->rows, ...$this->columns], true) ? self::items($source->items[$i] ?? []) : '<sharedItems/>';
            $fields .= '<cacheField name="' . self::escape($source->labels[$i]) . '" numFmtId="0">' . $items . '</cacheField>';
        }

        $last = Sheet::letters(count($source->keys) - 1) . $source->lastRow;

        return '<pivotCacheDefinition xmlns="' . self::MAIN . '" xmlns:r="' . self::OFFICE . '" refreshOnLoad="1" saveData="0" createdVersion="6" refreshedVersion="6" minRefreshableVersion="3">'
            . '<cacheSource type="worksheet"><worksheetSource ref="A' . $source->headerRow . ':' . $last . '" sheet="' . self::escape($source->name) . '"/></cacheSource>'
            . '<cacheFields count="' . count($source->keys) . '">' . $fields . '</cacheFields></pivotCacheDefinition>';
    }

    /**
     * @param list<int> $formats number format of each source column
     */
    public function table(Sheet $source, int $cacheId, array $formats, string $style): string
    {
        $position = fn (string $key): int => (int) array_search($key, $source->keys, true);
        $valueKeys = array_column($this->values, 0);
        $fields = '';

        foreach ($source->keys as $i => $key) {
            $axis = in_array($key, $this->rows, true) ? 'axisRow' : (in_array($key, $this->columns, true) ? 'axisCol' : '');
            $data = in_array($key, $valueKeys, true) ? ' dataField="1"' : '';

            if ($axis === '') {
                $fields .= '<pivotField' . $data . ' showAll="0"/>';

                continue;
            }

            $count = count($source->items[$i] ?? []);
            $items = '';

            for ($item = 0; $item < $count; $item++) {
                $items .= '<item x="' . $item . '"/>';
            }

            $fields .= '<pivotField axis="' . $axis . '"' . $data . ' showAll="0"><items count="' . ($count + 1) . '">' . $items . '<item t="default"/></items></pivotField>';
        }

        $list = static function (string $tag, array $indexes): string {
            if ($indexes === []) {
                return '';
            }

            return '<' . $tag . ' count="' . count($indexes) . '">'
                . implode('', array_map(static fn (int $i): string => '<field x="' . $i . '"/>', $indexes))
                . '</' . $tag . '>';
        };
        $across = array_map($position, $this->columns);

        // With several values, their names go across the top (field -2).
        if (count($this->values) > 1) {
            $across[] = -2;
        }

        $data = '';

        foreach ($this->values as [$key, $function]) {
            $i = $position($key);
            $title = Locale::choose(...self::FUNCTIONS[$function]) . ' ' . $source->labels[$i];
            $data .= '<dataField name="' . self::escape($title) . '" fld="' . $i . '"' . ($function === 'sum' ? '' : ' subtotal="' . $function . '"')
                . ' baseField="0" baseItem="0"' . ($function !== 'count' && $formats[$i] > 0 ? ' numFmtId="' . $formats[$i] . '"' : '') . '/>';
        }

        $firstData = $across === [] ? 1 : 2;

        return '<pivotTableDefinition xmlns="' . self::MAIN . '" name="' . self::escape($this->name) . '" cacheId="' . $cacheId . '"'
            . ' applyNumberFormats="0" applyBorderFormats="0" applyFontFormats="0" applyPatternFormats="0" applyAlignmentFormats="0" applyWidthHeightFormats="1"'
            . ' dataCaption="' . Locale::choose('Nilai', 'Values') . '" updatedVersion="6" minRefreshableVersion="3" useAutoFormatting="1" itemPrintTitles="1"'
            . ' createdVersion="6" indent="0" outline="1" outlineData="1" multipleFieldFilters="0">'
            . '<location ref="A3:C' . (3 + $firstData + 1) . '" firstHeaderRow="1" firstDataRow="' . $firstData . '" firstDataCol="1"/>'
            . '<pivotFields count="' . count($source->keys) . '">' . $fields . '</pivotFields>'
            . $list('rowFields', array_map($position, $this->rows))
            . $list('colFields', $across)
            . '<dataFields count="' . count($this->values) . '">' . $data . '</dataFields>'
            . '<pivotTableStyleInfo name="' . $style . '" showRowHeaders="1" showColHeaders="1" showRowStripes="0" showColStripes="0" showLastColumn="1"/>'
            . '</pivotTableDefinition>';
    }

    /**
     * The distinct values of an axis column, typed as they are in the cells.
     *
     * @param array<string, int|float|string|bool|\DateTimeImmutable|null> $values
     */
    private static function items(array $values): string
    {
        [$items, $types, $numbers, $dates] = ['', [], [], []];

        foreach ($values as $value) {
            if ($value === null) {
                $types['blank'] = true;
                $items .= '<m/>';
            } elseif ($value instanceof \DateTimeImmutable) {
                $types['date'] = true;
                $dates[] = $value->format('Y-m-d\TH:i:s');
                $items .= '<d v="' . end($dates) . '"/>';
            } elseif (is_bool($value)) {
                $types['other'] = true;
                $items .= '<b v="' . (int) $value . '"/>';
            } elseif (is_int($value) || is_float($value)) {
                $types['number'] = true;
                $numbers[] = $value;
                $items .= '<n v="' . $value . '"/>';
            } else {
                $types['string'] = true;
                $items .= '<s v="' . self::escape($value) . '"/>';
            }
        }

        $text = isset($types['string']) || isset($types['other']);
        $blank = isset($types['blank']);
        $attributes = '';

        if ($blank) {
            $attributes .= ' containsBlank="1"';
        }

        if (!$text) {
            $attributes .= ($blank ? '' : ' containsSemiMixedTypes="0"') . ' containsString="0"';

            if (isset($types['date']) && !isset($types['number'])) {
                $attributes .= ' containsNonDate="0" containsDate="1" minDate="' . min($dates ?: ['']) . '" maxDate="' . max($dates ?: ['']) . '"';
            }
        } elseif (isset($types['date']) || isset($types['number'])) {
            $attributes .= ' containsMixedTypes="1"';
        }

        if ($numbers !== []) {
            $whole = array_filter($numbers, static fn (int|float $number): bool => floor($number) != $number) === [];
            $attributes .= ' containsNumber="1"' . ($whole ? ' containsInteger="1"' : '') . ' minValue="' . min($numbers) . '" maxValue="' . max($numbers) . '"';
        }

        return '<sharedItems' . $attributes . ' count="' . count($values) . '">' . $items . '</sharedItems>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
