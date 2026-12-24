<?php

declare(strict_types=1);

namespace Exora\Excel;

use Exora\Core\Support\Locale;
use Exora\Http\Response;
use ZipArchive;

/**
 * A designed XLSX file (needs ext-zip).
 *
 *   return Excel::make()
 *       ->sheet('Sales', $rows, ['date' => Column::date('Date'), 'total' => Column::money('Total')])
 *       ->freezeHeader()->autoFilter()->totals(['total' => 'sum'])
 *       ->download('sales.xlsx');
 *
 * Methods after sheet() apply to the sheet added last.
 */
class Workbook
{
    /** More sheets than this are unusable and heavy to open. */
    private const MAX_SPLIT = 200;

    /** @var list<Sheet> */
    private array $sheets = [];

    private Theme $theme;

    public function __construct()
    {
        $this->theme = Theme::clean();
    }

    /**
     * "clean", "bold", "compact", or a Theme of your own, for every sheet.
     */
    public function theme(Theme|string $theme): static
    {
        $this->theme = is_string($theme) ? Theme::named($theme) : $theme;

        return $this;
    }

    /**
     * @param iterable<mixed>                 $rows    arrays or objects, such as models; read when saving
     * @param array<array-key, Column|string> $columns key => heading or Column; empty takes the first row's keys
     */
    public function sheet(string $name, iterable $rows, array $columns = []): static
    {
        $this->sheets[] = new Sheet($this->sheetName($name, array_map(static fn (Sheet $sheet): string => $sheet->name, $this->sheets)), $rows, $columns);

        return $this;
    }

    /**
     * Put rows under a heading per value, with a subtotal for the columns of
     * totals(). Sort the rows first if the headings should be in order.
     *
     * @param string|\Closure(mixed): mixed $by a key of the rows, or fn ($row): the value
     */
    public function groupBy(string|\Closure $by): static
    {
        $this->current()->groupBy = $by;

        return $this;
    }

    /**
     * Make one sheet per value, such as per branch or per month, in place of
     * the sheet added last.
     *
     * @param string|\Closure(mixed): mixed $by a key of the rows, or fn ($row): the value
     */
    public function splitSheets(string|\Closure $by): static
    {
        $this->current()->splitBy = $by;

        return $this;
    }

    /**
     * Add a sheet with a real PivotTable over the sheet added last; the person
     * opening the file can rearrange and filter it.
     *
     *   ->pivot(rows: 'branch', columns: 'month', sum: 'total')
     *
     * @param string|list<string>   $rows    keys down the side
     * @param string|list<string>   $columns keys across the top
     * @param string|list<string>   $sum     keys to add up
     * @param array<string, string> $values  other figures: key => "count", "average", "min", or "max"
     */
    public function pivot(string|array $rows, string|array $columns = [], string|array $sum = [], array $values = [], string $name = 'Pivot'): static
    {
        $figures = array_map(static fn (string $key): array => [$key, 'sum'], array_values((array) $sum));

        foreach ($values as $key => $function) {
            $figures[] = [(string) $key, $function];
        }

        $this->current()->pivots[] = new Pivot(array_values((array) $rows), array_values((array) $columns), $figures, $name);

        return $this;
    }

    /**
     * A title above the table, with lines under it.
     */
    public function title(string $title, string ...$lines): static
    {
        $this->current()->title = array_values([$title, ...$lines]);

        return $this;
    }

    /**
     * Keep the header in view while scrolling.
     */
    public function freezeHeader(): static
    {
        $this->current()->freeze = true;

        return $this;
    }

    public function autoFilter(): static
    {
        $this->current()->filter = true;

        return $this;
    }

    /**
     * A row under the table, calculated by the spreadsheet.
     *
     * @param array<string, string> $columns key => "sum", "average", "count", "min", or "max"
     */
    public function totals(array $columns): static
    {
        foreach ($columns as $function) {
            if (!in_array($function, ['sum', 'average', 'count', 'min', 'max'], true)) {
                throw new ExcelException("Unknown total [{$function}]. Use sum, average, count, min, or max.");
            }
        }

        $this->current()->totals = $columns;

        return $this;
    }

    /**
     * Colour a column's cells when they match, such as stock below 10.
     *
     * @param string $operator "<", "<=", ">", ">=", "=", "!=", or "between"
     * @param mixed  $second   the upper end for "between"
     */
    public function highlight(string $key, string $operator, mixed $value, string $fill = '#fecaca', string $color = '', mixed $second = null): static
    {
        if (!in_array($operator, ['<', '<=', '>', '>=', '=', '!=', 'between'], true)) {
            throw new ExcelException("Unknown operator [{$operator}].");
        }

        $this->current()->highlights[] = compact('key', 'operator', 'value', 'second', 'fill', 'color');

        return $this;
    }

    /**
     * Let a column's cells be picked from a list.
     *
     * @param list<string> $options
     */
    public function dropdown(string $key, array $options): static
    {
        // Excel stores the list as one comma-separated text of 255 characters.
        if ($options === [] || mb_strlen(implode(',', $options), 'UTF-8') > 255 || preg_grep('/[,"]/', $options) !== []) {
            throw new ExcelException('A dropdown needs options without commas or quotes, 255 characters in all.');
        }

        $this->current()->dropdowns[$key] = $options;

        return $this;
    }

    /**
     * Accept only numbers in this range in a column.
     */
    public function between(string $key, int|float $min, int|float $max): static
    {
        $this->current()->limits[$key] = [(float) $min, (float) $max];

        return $this;
    }

    /**
     * Join cells, such as "A1:C1".
     */
    public function merge(string $range): static
    {
        if (preg_match('/^[A-Z]{1,3}[0-9]{1,7}:[A-Z]{1,3}[0-9]{1,7}$/', $range) !== 1) {
            throw new ExcelException("Invalid range [{$range}]. Use the form A1:C1.");
        }

        $this->current()->merges[] = $range;

        return $this;
    }

    /**
     * Height in points of the header and the rows.
     */
    public function rowHeight(float $points): static
    {
        $this->current()->rowHeight = $points;

        return $this;
    }

    public function landscape(): static
    {
        $this->current()->landscape = true;

        return $this;
    }

    /**
     * "A3", "A4", "A5", "Letter", "Legal", or "F4", for printing.
     */
    public function paper(string $paper): static
    {
        $this->current()->paper = $paper;

        return $this;
    }

    /**
     * Print all columns on the width of one page.
     */
    public function fitToWidth(): static
    {
        $this->current()->fitToWidth = true;

        return $this;
    }

    public function save(string $path): void
    {
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'csv') {
            throw new ExcelException('A CSV file has no design; use Excel::save() for it.');
        }

        if (!class_exists(ZipArchive::class)) {
            throw new ExcelException('XLSX export needs the PHP zip extension.');
        }

        if ($this->sheets === []) {
            throw new ExcelException('Add at least one sheet.');
        }

        $styles = new Styles($this->theme);
        $files = [];
        $sheets = $this->expanded();

        try {
            foreach ($sheets as $sheet) {
                $file = tempnam(sys_get_temp_dir(), 'exora');

                if ($file === false) {
                    throw new ExcelException('Unable to create a temporary file.');
                }

                $files[] = $file;
                $sheet->write($file, $styles, $this->theme);
            }

            $this->pack($path, $sheets, $files, $styles);
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
        }
    }

    /**
     * The XLSX file's bytes.
     */
    public function output(): string
    {
        $temporary = tempnam(sys_get_temp_dir(), 'exora');

        if ($temporary === false) {
            throw new ExcelException('Unable to create a temporary file.');
        }

        try {
            $this->save($temporary);

            return (string) file_get_contents($temporary);
        } finally {
            @unlink($temporary);
        }
    }

    public function download(string $filename): Response
    {
        return Response::download($this->output(), $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    /**
     * @param list<Sheet>  $all
     * @param list<string> $files the worksheet XML of each sheet
     */
    private function pack(string $path, array $all, array $files, Styles $styles): void
    {
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new ExcelException("Unable to write [{$path}].");
        }

        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
        [$types, $relations, $sheets, $names, $caches] = ['', '', '', '', ''];
        // Pivot sheets follow their source sheet.
        $order = [];
        $taken = array_map(static fn (Sheet $sheet): string => $sheet->name, $all);

        foreach ($all as $i => $sheet) {
            $order[] = [$sheet->name, null];

            foreach ($sheet->pivots as $pivot) {
                $pivot->sheet = $this->sheetName($pivot->name, $taken);
                $taken[] = $pivot->sheet;
                $order[] = [$pivot->sheet, [$pivot, $sheet]];
            }
        }

        $style = $this->theme->pivotStyle;
        $tables = 0;
        // Relationship numbers: the sheets, then styles, then pivot caches.
        $next = count($order) + 1;

        foreach ($order as $position => [$sheetName, $pivotOf]) {
            $number = $position + 1;
            $types .= '<Override PartName="/xl/worksheets/sheet' . $number . '.xml" ContentType="' . $type . '.worksheet+xml"/>';
            $relations .= '<Relationship Id="rId' . $number . '" Type="' . $office . '/worksheet" Target="worksheets/sheet' . $number . '.xml"/>';
            $sheets .= '<sheet name="' . htmlspecialchars($sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '" sheetId="' . $number . '" r:id="rId' . $number . '"/>';

            if ($pivotOf === null) {
                continue;
            }

            [$pivot, $source] = $pivotOf;
            $tables++;
            $next++;
            $related = static fn (string $kind, string $target): string => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="' . $package . '/relationships"><Relationship Id="rId1" Type="' . $office . '/' . $kind . '" Target="' . $target . '"/></Relationships>';
            $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

            // The program fills the table in; until editing is allowed it cannot.
            $hint = Locale::choose(
                'Tabel kosong? Klik "Enable Editing" (Aktifkan Pengeditan) di bagian atas.',
                'Empty table? Click "Enable Editing" at the top.',
            );
            $note = Sheet::cell('A1', $hint, $styles->cell(['italic' => true, 'color' => '#808080']));
            $zip->addFromString("xl/worksheets/sheet{$number}.xml", $head . '<worksheet xmlns="' . $main . '"><sheetData><row r="1">' . $note . '</row></sheetData>'
                . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/></worksheet>');
            $zip->addFromString("xl/worksheets/_rels/sheet{$number}.xml.rels", $related('pivotTable', "../pivotTables/pivotTable{$tables}.xml"));
            $zip->addFromString("xl/pivotTables/pivotTable{$tables}.xml", $head . $pivot->table($source, $tables, $source->formats, $style));
            $zip->addFromString("xl/pivotTables/_rels/pivotTable{$tables}.xml.rels", $related('pivotCacheDefinition', "../pivotCache/pivotCacheDefinition{$tables}.xml"));
            $zip->addFromString("xl/pivotCache/pivotCacheDefinition{$tables}.xml", $head . $pivot->cache($source));

            $types .= '<Override PartName="/xl/pivotTables/pivotTable' . $tables . '.xml" ContentType="' . $type . '.pivotTable+xml"/>'
                . '<Override PartName="/xl/pivotCache/pivotCacheDefinition' . $tables . '.xml" ContentType="' . $type . '.pivotCacheDefinition+xml"/>';
            $relations .= '<Relationship Id="rId' . $next . '" Type="' . $office . '/pivotCacheDefinition" Target="pivotCache/pivotCacheDefinition' . $tables . '.xml"/>';
            $caches .= '<pivotCache cacheId="' . $tables . '" r:id="rId' . $next . '"/>';
        }

        foreach ($all as $i => $sheet) {
            $position = (int) array_search([$sheet->name, null], $order, true);

            // Repeat the header on every printed page.
            if ($sheet->headerRow > 0) {
                $quoted = htmlspecialchars("'" . str_replace("'", "''", $sheet->name) . "'", ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $names .= '<definedName name="_xlnm.Print_Titles" localSheetId="' . $position . '">' . $quoted . '!$' . $sheet->headerRow . ':$' . $sheet->headerRow . '</definedName>';
            }

            $zip->addFile($files[$i], 'xl/worksheets/sheet' . ($position + 1) . '.xml');
        }

        $parts = [
            '[Content_Types].xml' => '<Types xmlns="' . $package . '/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="' . $type . '.sheet.main+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="' . $type . '.styles+xml"/>'
                . $types . '</Types>',
            '_rels/.rels' => '<Relationships xmlns="' . $package . '/relationships">'
                . '<Relationship Id="rId1" Type="' . $office . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<workbook xmlns="' . $main . '" xmlns:r="' . $office . '"><sheets>' . $sheets . '</sheets>'
                . ($names === '' ? '' : '<definedNames>' . $names . '</definedNames>')
                // Formulas without a stored result are calculated on opening.
                . '<calcPr fullCalcOnLoad="1"/>' . ($caches === '' ? '' : '<pivotCaches>' . $caches . '</pivotCaches>') . '</workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="' . $package . '/relationships">' . $relations
                . '<Relationship Id="rId' . (count($order) + 1) . '" Type="' . $office . '/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => $styles->xml(),
        ];

        foreach ($parts as $part => $xml) {
            $zip->addFromString($part, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . $xml);
        }

        if (!$zip->close()) {
            throw new ExcelException("Unable to write [{$path}].");
        }
    }

    /**
     * The sheets to write: split ones replaced by their parts.
     *
     * @return list<Sheet>
     */
    private function expanded(): array
    {
        $result = [];
        $names = array_map(static fn (Sheet $sheet): string => $sheet->name, array_filter($this->sheets, static fn (Sheet $sheet): bool => $sheet->splitBy === null));

        foreach ($this->sheets as $sheet) {
            if ($sheet->splitBy === null) {
                $result[] = $sheet;

                continue;
            }

            $parts = $sheet->split();

            if (count($parts) > self::MAX_SPLIT) {
                throw new ExcelException('Splitting would make ' . count($parts) . ' sheets; ' . self::MAX_SPLIT . ' is the most. Group the rows instead.');
            }

            // Without rows there is nothing to split: keep the empty sheet.
            if ($parts === []) {
                $empty = clone $sheet;
                $empty->splitBy = null;
                $result[] = $empty;

                continue;
            }

            foreach ($parts as [$value, $part]) {
                $part->name = $this->sheetName($value, $names);
                $names[] = $part->name;
                $result[] = $part;
            }
        }

        return $result;
    }

    /**
     * Within Excel's rules: 31 characters, none of []:*?/\, and unique.
     *
     * @param array<array-key, string> $others names already used
     */
    private function sheetName(string $name, array $others): string
    {
        $name = (string) preg_replace('/[\[\]:*?\/\\\\]+/', ' ', mb_scrub($name, 'UTF-8'));
        $name = trim((string) preg_replace('/ {2,}/', ' ', $name), " '");
        $name = mb_substr($name !== '' ? $name : 'Sheet' . (count($others) + 1), 0, 31, 'UTF-8');
        $taken = array_map(static fn (string $other): string => mb_strtolower($other, 'UTF-8'), $others);
        $candidate = $name;

        for ($i = 2; in_array(mb_strtolower($candidate, 'UTF-8'), $taken, true); $i++) {
            $suffix = " ({$i})";
            $candidate = mb_substr($name, 0, 31 - strlen($suffix), 'UTF-8') . $suffix;
        }

        return $candidate;
    }

    private function current(): Sheet
    {
        return $this->sheets === [] ? throw new ExcelException('Call sheet() first.') : $this->sheets[array_key_last($this->sheets)];
    }
}
