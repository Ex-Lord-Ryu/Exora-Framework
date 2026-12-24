<?php

declare(strict_types=1);

namespace Exora\Excel;

use XMLReader;
use ZipArchive;

/**
 * Reads the first sheet of an XLSX file, or a CSV file, row by row. Files come
 * from users, so every size is bounded and nothing in them is trusted.
 *
 * @internal use Excel::read()
 */
class Reader
{
    private const MAX_COLUMNS = 1000;

    private const MAX_CSV_BYTES = 50 * 1024 * 1024;

    private const MAX_SHEET_BYTES = 100 * 1024 * 1024;

    private const MAX_STRINGS_BYTES = 20 * 1024 * 1024;

    private const MAX_PART_BYTES = 5 * 1024 * 1024;

    /** Built-in number formats that show a date or a time. */
    private const DATE_FORMATS = [14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47];

    /**
     * The format is taken from the content, not the name: an upload's temporary
     * file has no extension.
     *
     * @param int|string|null $sheet XLSX only: its name, or its position from 1
     *
     * @return \Generator<int, list<string|int|float|bool|null>> keyed by row number
     */
    public static function rows(string $path, int|string|null $sheet = null): \Generator
    {
        $head = is_file($path) ? file_get_contents($path, false, null, 0, 8192) : false;

        if ($head === false) {
            throw new ExcelException('The file cannot be opened.');
        }

        if (str_starts_with($head, "PK\x03\x04")) {
            yield from self::xlsx($path, $sheet);
        } elseif (str_starts_with($head, "\xD0\xCF\x11\xE0")) {
            throw new ExcelException('The old .xls format is not supported. Save the file as .xlsx or .csv.');
        } elseif (str_contains($head, "\0")) {
            throw new ExcelException('This is not an XLSX or CSV file.');
        } elseif ($sheet !== null && $sheet !== 1) {
            throw new ExcelException('A CSV file has only one sheet.');
        } else {
            yield from self::csv($path);
        }
    }

    /**
     * @return \Generator<int, list<string|null>>
     */
    private static function csv(string $path): \Generator
    {
        if ((int) filesize($path) > self::MAX_CSV_BYTES) {
            throw new ExcelException('The file is too large.');
        }

        $file = fopen($path, 'rb');

        if ($file === false) {
            throw new ExcelException('The file cannot be opened.');
        }

        try {
            // Excel writes ";" where the comma is the decimal separator.
            $first = (string) fgets($file);
            $delimiter = ',';

            foreach ([';', "\t"] as $candidate) {
                if (substr_count($first, $candidate) > substr_count($first, $delimiter)) {
                    $delimiter = $candidate;
                }
            }

            fseek($file, str_starts_with($first, "\xEF\xBB\xBF") ? 3 : 0);

            for ($number = 1; ($cells = fgetcsv($file, null, $delimiter, '"', '')) !== false; $number++) {
                if (count($cells) > self::MAX_COLUMNS) {
                    throw new ExcelException('The file has too many columns.');
                }

                yield $number => array_map(self::csvValue(...), $cells);
            }
        } finally {
            fclose($file);
        }
    }

    private static function csvValue(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = (string) mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        }

        // The quote Excel::save() adds to stop formulas is not part of the value.
        return preg_match('/^\'[=+\-@\t\r]/', $value) === 1 ? substr($value, 1) : $value;
    }

    /**
     * @return \Generator<int, list<string|int|float|bool|null>>
     */
    private static function xlsx(string $path, int|string|null $wanted): \Generator
    {
        if (!class_exists(ZipArchive::class) || !class_exists(XMLReader::class)) {
            throw new ExcelException('Reading XLSX needs the PHP zip and xmlreader extensions.');
        }

        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ExcelException('The file is damaged.');
        }

        /** @var list<string> $temporary */
        $temporary = [];

        try {
            [$sheet, $date1904] = self::workbook($zip, $temporary, $wanted);
            $strings = self::strings($zip, $temporary);
            $dates = self::dateStyles($zip, $temporary);
            $xml = self::part($zip, $sheet, self::MAX_SHEET_BYTES, $temporary)
                ?? throw new ExcelException('The file has no sheet.');

            yield from self::sheet($xml, $strings, $dates, $date1904);
        } finally {
            $zip->close();

            foreach ($temporary as $file) {
                @unlink($file);
            }
        }
    }

    /**
     * Unpack one entry, counting the bytes: the size in the archive can lie.
     *
     * @param list<string> $temporary files to remove afterwards
     */
    private static function part(ZipArchive $zip, string $name, int $limit, array &$temporary): ?string
    {
        if ($zip->locateName($name) === false) {
            return null;
        }

        $in = $zip->getStream($name);
        $path = tempnam(sys_get_temp_dir(), 'exora');
        $out = $path === false ? false : fopen($path, 'wb');

        if ($in === false || $path === false || $out === false) {
            throw new ExcelException('The file is damaged.');
        }

        $temporary[] = $path;
        $bytes = stream_copy_to_stream($in, $out, $limit + 1);
        fclose($in);
        fclose($out);

        if ($bytes === false || $bytes > $limit) {
            throw new ExcelException('The file is too large.');
        }

        return $path;
    }

    /**
     * Every node of an XML file. A document type, which XLSX never has, and a
     * truncated file are refused.
     *
     * @return \Generator<int, XMLReader>
     */
    private static function nodes(string $path): \Generator
    {
        $reader = new XMLReader();

        if (!$reader->open($path, null, LIBXML_NONET)) {
            throw new ExcelException('The file is damaged.');
        }

        $closed = false;

        try {
            while (@$reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    throw new ExcelException('The file is not a valid spreadsheet.');
                }

                if ($reader->depth === 0 && ($reader->nodeType === XMLReader::END_ELEMENT || ($reader->nodeType === XMLReader::ELEMENT && $reader->isEmptyElement))) {
                    $closed = true;
                }

                yield $reader;
            }
        } finally {
            $reader->close();
        }

        if (!$closed) {
            throw new ExcelException('The file is damaged.');
        }
    }

    /**
     * The names of an XLSX file's sheets.
     *
     * @return list<string>
     */
    public static function sheetNames(string $path): array
    {
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ExcelException('This is not an XLSX file.');
        }

        /** @var list<string> $temporary */
        $temporary = [];

        try {
            $workbook = self::part($zip, 'xl/workbook.xml', self::MAX_PART_BYTES, $temporary)
                ?? throw new ExcelException('This is not an XLSX file.');
            $names = [];

            foreach (self::nodes($workbook) as $node) {
                if ($node->nodeType === XMLReader::ELEMENT && $node->localName === 'sheet') {
                    $names[] = (string) $node->getAttribute('name');
                }
            }

            return $names;
        } finally {
            $zip->close();

            foreach ($temporary as $file) {
                @unlink($file);
            }
        }
    }

    /**
     * @param list<string> $temporary
     * @return array{0: string, 1: bool} the wanted sheet's entry, and whether dates count from 1904
     */
    private static function workbook(ZipArchive $zip, array &$temporary, int|string|null $wanted): array
    {
        $workbook = self::part($zip, 'xl/workbook.xml', self::MAX_PART_BYTES, $temporary);
        $relations = self::part($zip, 'xl/_rels/workbook.xml.rels', self::MAX_PART_BYTES, $temporary);

        if ($workbook === null || $relations === null) {
            throw new ExcelException('This is not an XLSX file.');
        }

        $id = null;
        $date1904 = false;
        $position = 0;

        foreach (self::nodes($workbook) as $node) {
            if ($node->nodeType !== XMLReader::ELEMENT) {
                continue;
            }

            if ($node->localName === 'workbookPr') {
                $date1904 = in_array($node->getAttribute('date1904'), ['1', 'true'], true);
            } elseif ($node->localName === 'sheet') {
                $position++;
                $matches = match (true) {
                    $wanted === null => $position === 1,
                    is_int($wanted) => $position === $wanted,
                    default => mb_strtolower((string) $node->getAttribute('name'), 'UTF-8') === mb_strtolower($wanted, 'UTF-8'),
                };

                if ($matches) {
                    $id = $node->getAttributeNs('id', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                }
            }
        }

        if ($id === null && $wanted !== null) {
            throw new ExcelException("The file has no sheet [{$wanted}].");
        }

        foreach (self::nodes($relations) as $node) {
            if ($node->nodeType === XMLReader::ELEMENT && $node->localName === 'Relationship' && $node->getAttribute('Id') === $id) {
                $target = (string) $node->getAttribute('Target');

                return [str_starts_with($target, '/') ? substr($target, 1) : 'xl/' . $target, $date1904];
            }
        }

        throw new ExcelException('The file has no sheet.');
    }

    /**
     * The table of texts that cells refer to by number.
     *
     * @param list<string> $temporary
     * @return list<string>
     */
    private static function strings(ZipArchive $zip, array &$temporary): array
    {
        $path = self::part($zip, 'xl/sharedStrings.xml', self::MAX_STRINGS_BYTES, $temporary);
        $strings = [];

        if ($path === null) {
            return $strings;
        }

        $text = '';
        $inText = false;
        $phonetic = false;

        foreach (self::nodes($path) as $node) {
            if ($node->nodeType === XMLReader::ELEMENT) {
                if ($node->localName === 'si') {
                    $text = '';

                    if ($node->isEmptyElement) {
                        $strings[] = '';
                    }
                } elseif ($node->localName === 'rPh') {
                    $phonetic = !$node->isEmptyElement;
                } elseif ($node->localName === 't') {
                    $inText = !$phonetic && !$node->isEmptyElement;
                }
            } elseif ($node->nodeType === XMLReader::END_ELEMENT) {
                if ($node->localName === 'si') {
                    $strings[] = $text;
                } elseif ($node->localName === 'rPh') {
                    $phonetic = false;
                } elseif ($node->localName === 't') {
                    $inText = false;
                }
            } elseif ($inText) {
                $text .= $node->value;
            }
        }

        return $strings;
    }

    /**
     * Which cell styles show their number as a date.
     *
     * @param list<string> $temporary
     * @return array<int, true> keyed by style number
     */
    private static function dateStyles(ZipArchive $zip, array &$temporary): array
    {
        $path = self::part($zip, 'xl/styles.xml', self::MAX_PART_BYTES, $temporary);
        $dates = [];

        if ($path === null) {
            return $dates;
        }

        $formats = array_fill_keys(self::DATE_FORMATS, true);
        $inCells = false;
        $style = 0;

        foreach (self::nodes($path) as $node) {
            if ($node->localName === 'cellXfs') {
                $inCells = $node->nodeType === XMLReader::ELEMENT;
            } elseif ($node->nodeType !== XMLReader::ELEMENT) {
                continue;
            } elseif ($node->localName === 'numFmt') {
                // Quoted text, [colours], and escaped characters are not date parts.
                $code = (string) preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./', '', (string) $node->getAttribute('formatCode'));
                $formats[(int) $node->getAttribute('numFmtId')] = preg_match('/[ymdhs]/i', $code) === 1;
            } elseif ($inCells && $node->localName === 'xf') {
                if ($formats[(int) $node->getAttribute('numFmtId')] ?? false) {
                    $dates[$style] = true;
                }

                $style++;
            }
        }

        return $dates;
    }

    /**
     * @param list<string> $strings
     * @param array<int, true> $dates
     * @return \Generator<int, list<string|int|float|bool|null>>
     */
    private static function sheet(string $path, array $strings, array $dates, bool $date1904): \Generator
    {
        $number = 0;
        $cells = [];
        $column = -1;
        $type = '';
        $style = 0;
        $text = '';
        $inValue = false;

        foreach (self::nodes($path) as $node) {
            $name = $node->localName;

            if ($node->nodeType === XMLReader::ELEMENT) {
                if ($name === 'row') {
                    $number = max($number + 1, (int) $node->getAttribute('r'));
                    $cells = [];
                    $column = -1;
                } elseif ($name === 'c') {
                    $column = self::columnIndex((string) $node->getAttribute('r'), $column + 1);
                    $type = (string) $node->getAttribute('t');
                    $style = (int) $node->getAttribute('s');
                    $text = '';
                } elseif ($name === 'v' || $name === 't') {
                    $inValue = !$node->isEmptyElement;
                }
            } elseif ($node->nodeType === XMLReader::END_ELEMENT) {
                if ($name === 'v' || $name === 't') {
                    $inValue = false;
                } elseif ($name === 'c') {
                    $value = self::value($text, $type, isset($dates[$style]), $date1904, $strings);

                    if ($value !== null) {
                        $cells[$column] = $value;
                    }
                } elseif ($name === 'row' && $cells !== []) {
                    $row = [];

                    for ($i = 0, $last = max(array_keys($cells)); $i <= $last; $i++) {
                        $row[] = $cells[$i] ?? null;
                    }

                    yield $number => $row;
                }
            } elseif ($inValue) {
                $text .= $node->value;
            }
        }
    }

    /**
     * "C7" => 2; without a reference, the next column.
     */
    private static function columnIndex(string $reference, int $next): int
    {
        if (preg_match('/^([A-Z]{1,3})\d/', $reference, $match) === 1) {
            $next = 0;

            foreach (str_split($match[1]) as $letter) {
                $next = $next * 26 + ord($letter) - 64;
            }

            $next--;
        }

        if ($next >= self::MAX_COLUMNS) {
            throw new ExcelException('The file has too many columns.');
        }

        return $next;
    }

    /**
     * @param list<string> $strings
     */
    private static function value(string $text, string $type, bool $date, bool $date1904, array $strings): string|int|float|bool|null
    {
        if ($type === 's') {
            $text = $strings[(int) $text] ?? '';
        }

        if ($text === '' || $type === 'e') {
            return null;
        }

        if ($type === 'b') {
            return $text === '1';
        }

        if (($type !== '' && $type !== 'n') || !is_numeric($text)) {
            return $text;
        }

        $number = (float) $text;

        if ($date && $number >= 0 && $number < 2958466) {
            return self::date($number + ($date1904 ? 1462 : 0));
        }

        return preg_match('/^-?\d{1,15}$/', $text) === 1 ? (int) $text : $number;
    }

    /**
     * Excel counts days since 1899-12-30.
     */
    private static function date(float $serial): string
    {
        $days = (int) floor($serial);
        $seconds = (int) round(($serial - $days) * 86400);

        if ($days === 0) {
            return gmdate('H:i:s', $seconds);
        }

        return gmdate($seconds === 0 ? 'Y-m-d' : 'Y-m-d H:i:s', ($days - 25569) * 86400 + $seconds);
    }
}
