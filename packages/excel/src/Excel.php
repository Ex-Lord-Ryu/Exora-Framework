<?php

declare(strict_types=1);

namespace Exora\Excel;

use DateTimeInterface;
use Exora\Core\Support\Locale;
use Exora\Database\DB;
use Exora\Http\Response;
use Psr\Http\Message\UploadedFileInterface;
use ZipArchive;

/**
 * Write, read, and import XLSX (needs ext-zip and ext-xmlreader) and CSV files.
 *
 * Text is always written as text, so a value such as "=1+1" typed by a user is
 * never run as a formula by the spreadsheet program.
 */
class Excel
{
    private const MAX_ROWS = 1048576;

    private const MAX_CELL = 32767;

    private const XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    /**
     * A designed workbook: styles, formats, totals, and more. See Workbook.
     */
    public static function make(): Workbook
    {
        return new Workbook();
    }

    /**
     * A formula for a cell of a designed workbook: Excel::formula('=B{row}*C{row}').
     * Only your code can make one; text that starts with "=" stays text.
     */
    public static function formula(string $expression): Formula
    {
        return new Formula($expression);
    }

    /**
     * Open a file to tidy it up: split joined columns, check, pivot, import.
     *
     * @param int|string|null $sheet    XLSX only: its name, or its position from 1
     * @param int             $skip     rows above the table to ignore, such as titles
     * @param ?bool           $headings whether the first row names the columns; null works it out
     * @param ?string         $locale   "id" or "en", for written numbers and dates; null follows the app
     */
    public static function open(
        string|UploadedFileInterface $file,
        int|string|null $sheet = null,
        int $skip = 0,
        ?bool $headings = null,
        ?string $locale = null,
        int $maxRows = 100000,
    ): Data {
        $rows = self::withPath($file, static function (string $path) use ($sheet, $skip, $maxRows): array {
            $rows = [];

            foreach (Reader::rows($path, $sheet) as $number => $cells) {
                if ($number <= $skip || array_filter($cells, static fn (mixed $cell): bool => $cell !== null) === []) {
                    continue;
                }

                // One more than the limit: the first may be the heading.
                if (count($rows) > $maxRows) {
                    throw new ExcelException("The file has more than {$maxRows} rows.");
                }

                $rows[$number] = $cells;
            }

            return $rows;
        });

        return new Data($rows, $headings, $locale ?? Locale::choose('id', 'en'));
    }

    /**
     * The names of an XLSX file's sheets.
     *
     * @return list<string>
     */
    public static function sheets(string|UploadedFileInterface $file): array
    {
        return self::withPath($file, Reader::sheetNames(...));
    }

    /**
     * @template T
     *
     * @param callable(string): T $use
     *
     * @return T
     */
    private static function withPath(string|UploadedFileInterface $file, callable $use): mixed
    {
        if (!$file instanceof UploadedFileInterface) {
            return $use($file);
        }

        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new ExcelException('The upload failed.');
        }

        $temporary = self::temporaryFile();

        try {
            file_put_contents($temporary, (string) $file->getStream());

            return $use($temporary);
        } finally {
            @unlink($temporary);
        }
    }

    /**
     * Write a file; a name ending in ".csv" gives CSV, anything else XLSX.
     *
     * @param iterable<array<array-key, mixed>> $rows
     * @param list<string> $headings
     */
    public static function save(string $path, iterable $rows, array $headings = []): void
    {
        if (self::isCsv($path)) {
            self::writeCsv($path, $rows, $headings);
        } else {
            self::writeXlsx($path, $rows, $headings);
        }
    }

    /**
     * @param iterable<array<array-key, mixed>> $rows
     * @param list<string> $headings
     */
    public static function download(string $filename, iterable $rows, array $headings = []): Response
    {
        $temporary = self::temporaryFile();

        try {
            if (self::isCsv($filename)) {
                self::writeCsv($temporary, $rows, $headings);
                $type = 'text/csv; charset=UTF-8';
            } else {
                self::writeXlsx($temporary, $rows, $headings);
                $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
            }

            return Response::download((string) file_get_contents($temporary), $filename, $type);
        } finally {
            @unlink($temporary);
        }
    }

    /**
     * The rows of an XLSX file's first sheet, or of a CSV file, keyed by row
     * number. With $headings, the first row names the columns: "Nama Lengkap"
     * becomes the key "nama_lengkap". Empty rows are skipped.
     *
     * @return \Generator<int, array<array-key, string|int|float|bool|null>>
     * @throws ExcelException
     */
    public static function read(string|UploadedFileInterface $file, bool $headings = true, int $maxRows = 100000): \Generator
    {
        $temporary = null;

        if ($file instanceof UploadedFileInterface) {
            if ($file->getError() !== UPLOAD_ERR_OK) {
                throw new ExcelException('The upload failed.');
            }

            $temporary = self::temporaryFile();
            file_put_contents($temporary, (string) $file->getStream());
        }

        try {
            $keys = null;
            $count = 0;

            foreach (Reader::rows($temporary ?? (string) $file) as $number => $cells) {
                if (array_filter($cells, static fn (mixed $cell): bool => $cell !== null) === []) {
                    continue;
                }

                if ($headings && $keys === null) {
                    $keys = self::keys($cells);
                    continue;
                }

                if (++$count > $maxRows) {
                    throw new ExcelException("The file has more than {$maxRows} rows.");
                }

                if ($keys === null) {
                    yield $number => $cells;
                    continue;
                }

                $row = [];

                foreach ($keys as $index => $key) {
                    $row[$key] = $cells[$index] ?? null;
                }

                yield $number => $row;
            }
        } finally {
            if ($temporary !== null) {
                @unlink($temporary);
            }
        }
    }

    /**
     * Read a file with headings, validate every row, and save it. All or
     * nothing: when any row fails, the database changes are rolled back and the
     * result lists the errors. $save receives the validated columns only.
     *
     * @param array<string, string|list<string>> $rules keyed by column
     * @param callable(array<string, mixed>): mixed $save
     * @param array<string, string> $attributes column names used in messages
     * @throws ExcelException
     */
    public static function import(
        string|UploadedFileInterface $file,
        array $rules,
        callable $save,
        array $attributes = [],
        int $maxRows = 10000,
    ): ImportResult {
        $errors = [];
        $saved = 0;
        $rollback = new \RuntimeException('Import rolled back.');

        $run = static function () use ($file, $rules, $save, $attributes, $maxRows, $rollback, &$errors, &$saved): void {
            foreach (self::read($file, true, $maxRows) as $number => $row) {
                $validator = validator($row, $rules, [], $attributes);

                if ($validator->fails()) {
                    $errors[$number] = array_merge(...array_values($validator->errors()->toArray()));

                    // Enough to show; no need to check the rest.
                    if (count($errors) >= 100) {
                        break;
                    }
                } elseif ($errors === []) {
                    // Saved as we go, so "unique" also sees duplicates within the file.
                    $save($validator->validated());
                    $saved++;
                }
            }

            if ($errors !== []) {
                throw $rollback;
            }
        };

        try {
            if (class_exists(DB::class) && DB::getManager() !== null) {
                DB::transaction(static fn () => $run());
            } else {
                $run();
            }
        } catch (\RuntimeException $e) {
            if ($e !== $rollback) {
                throw $e;
            }

            return new ImportResult(0, $errors);
        }

        return new ImportResult($saved);
    }

    /**
     * @param array<array-key, mixed> $cells
     * @return array<int, string> column number => key
     */
    private static function keys(array $cells): array
    {
        $keys = [];

        foreach (array_values($cells) as $index => $cell) {
            $key = (string) preg_replace('/\s+/u', '_', mb_strtolower(trim((string) $cell), 'UTF-8'));

            if ($key === '') {
                continue;
            }

            if (in_array($key, $keys, true)) {
                throw new ExcelException("Two columns are named [{$key}].");
            }

            $keys[$index] = $key;
        }

        return $keys;
    }

    private static function isCsv(string $name): bool
    {
        return strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'csv';
    }

    private static function temporaryFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'exora');

        if ($path === false) {
            throw new \RuntimeException('Unable to create a temporary file.');
        }

        return $path;
    }

    /**
     * @param iterable<array<array-key, mixed>> $rows
     * @param list<string> $headings
     */
    private static function writeCsv(string $path, iterable $rows, array $headings): void
    {
        $file = fopen($path, 'wb');

        if ($file === false) {
            throw new \RuntimeException("Unable to write [{$path}].");
        }

        // The byte order mark makes Excel read the file as UTF-8.
        fwrite($file, "\xEF\xBB\xBF");

        foreach (self::withHeadings($rows, $headings) as $row) {
            fputcsv($file, array_map(self::csvValue(...), array_values($row)), ',', '"', '');
        }

        fclose($file);
    }

    private static function csvValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        $text = self::text($value);

        // CSV has no cell types: a leading quote stops formulas.
        return $text !== '' && str_contains("=+-@\t\r", $text[0]) && !is_numeric($text) ? "'" . $text : $text;
    }

    /**
     * @param iterable<array<array-key, mixed>> $rows
     * @param list<string> $headings
     */
    private static function writeXlsx(string $path, iterable $rows, array $headings): void
    {
        if (!class_exists(ZipArchive::class)) {
            throw new \RuntimeException('XLSX export needs the PHP zip extension. Enable it, or export .csv.');
        }

        // The sheet goes to disk row by row, so large exports stay small in memory.
        $sheet = self::temporaryFile();

        try {
            self::writeSheet($sheet, $rows, $headings);

            $zip = new ZipArchive();

            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException("Unable to write [{$path}].");
            }

            foreach (self::parts() as $name => $xml) {
                $zip->addFromString($name, self::XML . $xml);
            }

            $zip->addFile($sheet, 'xl/worksheets/sheet1.xml');

            if (!$zip->close()) {
                throw new \RuntimeException("Unable to write [{$path}].");
            }
        } finally {
            @unlink($sheet);
        }
    }

    /**
     * @param iterable<array<array-key, mixed>> $rows
     * @param list<string> $headings
     */
    private static function writeSheet(string $path, iterable $rows, array $headings): void
    {
        $file = fopen($path, 'wb');

        if ($file === false) {
            throw new \RuntimeException("Unable to write [{$path}].");
        }

        fwrite($file, self::XML . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>');
        $number = 0;

        foreach (self::withHeadings($rows, $headings) as $row) {
            if (++$number > self::MAX_ROWS) {
                throw new \RuntimeException('A sheet holds at most ' . self::MAX_ROWS . ' rows.');
            }

            // Style 1 is the bold heading row.
            $style = $number === 1 && $headings !== [] ? ' s="1"' : '';
            $cells = '';

            foreach (array_values($row) as $index => $value) {
                $cells .= self::cell(self::column($index) . $number, $value, $style);
            }

            fwrite($file, '<row r="' . $number . '">' . $cells . '</row>');
        }

        fwrite($file, '</sheetData></worksheet>');
        fclose($file);
    }

    private static function cell(string $reference, mixed $value, string $style): string
    {
        $open = '<c r="' . $reference . '"' . $style;

        if ($value === null) {
            return $open . '/>';
        }

        if (is_bool($value)) {
            return $open . ' t="b"><v>' . (int) $value . '</v></c>';
        }

        if (is_int($value) || (is_float($value) && is_finite($value))) {
            return $open . '><v>' . $value . '</v></c>';
        }

        $text = htmlspecialchars(self::text($value), ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return $open . ' t="inlineStr"><is><t xml:space="preserve">' . $text . '</t></is></c>';
    }

    /**
     * Valid UTF-8 without characters XML forbids, cut to Excel's cell limit.
     *
     * @internal
     */
    public static function text(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if (!is_scalar($value) && !$value instanceof \Stringable) {
            throw new \InvalidArgumentException('A cell must be a scalar, null, a date, or a Stringable.');
        }

        $text = mb_scrub((string) $value, 'UTF-8');
        $text = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);

        return mb_substr($text, 0, self::MAX_CELL, 'UTF-8');
    }

    /**
     * 0 => A, 25 => Z, 26 => AA.
     */
    private static function column(int $index): string
    {
        $letters = '';

        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $letters = chr(65 + ($index - 1) % 26) . $letters;
        }

        return $letters;
    }

    /**
     * @param iterable<array<array-key, mixed>> $rows
     * @param list<string> $headings
     * @return \Generator<int, array<array-key, mixed>>
     */
    private static function withHeadings(iterable $rows, array $headings): \Generator
    {
        if ($headings !== []) {
            yield $headings;
        }

        foreach ($rows as $row) {
            yield $row;
        }
    }

    /**
     * The fixed parts of a workbook with one sheet.
     *
     * @return array<string, string>
     */
    private static function parts(): array
    {
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';

        return [
            '[Content_Types].xml' => '<Types xmlns="' . $package . '/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="' . $type . '.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="' . $type . '.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="' . $type . '.styles+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<Relationships xmlns="' . $package . '/relationships">'
                . '<Relationship Id="rId1" Type="' . $office . '/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => '<workbook xmlns="' . $main . '" xmlns:r="' . $office . '">'
                . '<sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="' . $package . '/relationships">'
                . '<Relationship Id="rId1" Type="' . $office . '/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="' . $office . '/styles" Target="styles.xml"/>'
                . '</Relationships>',
            'xl/styles.xml' => '<styleSheet xmlns="' . $main . '">'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
                . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
                . '</styleSheet>',
        ];
    }
}
