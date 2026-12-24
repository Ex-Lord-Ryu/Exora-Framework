<?php

declare(strict_types=1);

namespace Exora\Excel;

use Exora\Core\Support\Locale;
use Exora\Database\DB;

/**
 * A file opened for tidying up, made with Excel::open():
 *
 *   $data = Excel::open($file)->splitColumn('A', by: ';', into: ['product', 'month', 'quantity']);
 *   $data->preview(10);
 *   $data->problems();
 *   return $data->pivot(rows: 'product', columns: 'month', sum: 'quantity')->download('summary.xlsx');
 *
 * Rows that cannot be read properly are listed by problems(), never shifted or
 * dropped without a word: saving and importing refuse them until fixed, or
 * until skipProblems() says to leave them out.
 */
class Data
{
    private const DELIMITERS = [';', "\t", '|', ','];

    /** @var list<string>|null null until it is known whether the first row is a heading */
    private ?array $keys = null;

    /** @var list<string> */
    private array $labels = [];

    /** @var array<int, list<string>> rows that could not be split */
    private array $broken = [];

    private bool $skip = false;

    /**
     * @internal use Excel::open()
     *
     * @param array<int, list<mixed>> $rows     row number => cells
     * @param ?bool                   $headings whether the first row names the columns; null to work it out
     */
    public function __construct(private array $rows, private ?bool $headings, private readonly string $locale)
    {
    }

    /**
     * Cut one column holding joined values, such as "Coffee;Jan;10", into
     * several.
     *
     * @param string       $column a letter such as "A", or a heading
     * @param ?string      $by     the separator; null to recognise ";", tab, "|", or ","
     * @param list<string> $into   names of the new columns
     */
    public function splitColumn(string $column, ?string $by = null, array $into = []): static
    {
        if ($by === '') {
            throw new ExcelException('The separator cannot be empty.');
        }

        // By heading, the heading must be settled first; by letter it can wait.
        if ($this->keys === null && preg_match('/^[A-Z]{1,3}$/', $column) !== 1) {
            $this->settle();
        }

        $at = $this->position($column);

        // A CSV file whose separator was already recognised arrives split.
        if ($this->keys === null && $at === 0 && count($into) > 1 && $this->alreadySplit(count($into), $by)) {
            return $this->named($into);
        }

        $by ??= $this->delimiter($at, count($into));
        $into = $into !== [] ? $into : $this->partNames($at, $by);
        $count = count($into);
        $parts = fn (array $cells): array => self::parts($cells[$at] ?? null, $by);

        if ($this->keys === null) {
            $this->settleSplit($parts, $into);
        }

        /** @var list<string> $keys */
        $keys = $this->keys;
        $names = array_map(self::key(...), $into);

        foreach ($names as $name) {
            if ($name === '' || count(array_keys($names, $name, true)) > 1 || (in_array($name, $keys, true) && ($keys[$at] ?? null) !== $name)) {
                throw new ExcelException("Every new column needs its own name; check [{$name}].");
            }
        }

        foreach ($this->rows as $number => $cells) {
            $pieces = $parts($cells);

            if (count($pieces) !== $count) {
                $this->broken[$number] = [Locale::choose(
                    'Ada ' . count($pieces) . " bagian, seharusnya {$count}: ",
                    'Found ' . count($pieces) . " parts instead of {$count}: ",
                ) . self::show($cells[$at] ?? null)];
                unset($this->rows[$number]);

                continue;
            }

            $cells = array_pad($cells, max(count($keys), $at + 1), null);
            array_splice($cells, $at, 1, $pieces);
            $this->rows[$number] = $cells;
        }

        array_splice($keys, $at, 1, $names);
        $this->keys = $keys;
        array_splice($this->labels, $at, 1, array_map(static fn (string $name): string => ucfirst(str_replace('_', ' ', $name)), $into));

        return $this;
    }

    private function alreadySplit(int $count, ?string $by): bool
    {
        if ($this->rows === [] || max(array_map('count', $this->rows)) !== $count) {
            return false;
        }

        foreach ($this->rows as $cells) {
            foreach ($by === null || $by === '' ? self::DELIMITERS : [$by] as $delimiter) {
                if (count(self::parts($cells[0] ?? null, $delimiter)) === $count) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Name the columns of a table that needs no splitting.
     *
     * @param list<string> $into
     */
    private function named(array $into): static
    {
        $count = count($into);

        foreach ($this->rows as $number => $cells) {
            if (count($cells) !== $count) {
                $this->broken[$number] = [Locale::choose(
                    'Ada ' . count($cells) . " bagian, seharusnya {$count}: ",
                    'Found ' . count($cells) . " parts instead of {$count}: ",
                ) . self::show($cells[0] ?? null)];
                unset($this->rows[$number]);
            }
        }

        $this->settleSplit(static fn (array $cells): array => $cells, $into);
        $this->keys = array_map(self::key(...), $into);
        $this->labels = array_map(static fn (string $name): string => ucfirst(str_replace('_', ' ', $name)), $into);

        if (count(array_unique($this->keys)) !== $count || in_array('', $this->keys, true)) {
            throw new ExcelException('Every new column needs its own name.');
        }

        return $this;
    }

    /**
     * Turn columns such as Jan, Feb, and Mar into one row each.
     *
     * @param list<string> $columns the columns to turn into rows
     * @param string       $name    the new column holding their headings
     * @param string       $value   the new column holding their values
     */
    public function unpivot(array $columns, string $name = 'name', string $value = 'value'): static
    {
        $this->settle();
        $at = array_map($this->position(...), $columns);

        if ($at === []) {
            throw new ExcelException('Say which columns to turn into rows.');
        }

        /** @var list<string> $keys */
        $keys = $this->keys;
        $keep = array_values(array_diff(array_keys($keys), $at));
        $result = [];
        $numbers = [];

        foreach ($this->rows as $number => $cells) {
            foreach ($at as $column) {
                if (($cells[$column] ?? null) === null || $cells[$column] === '') {
                    continue;
                }

                $result[] = [...array_map(static fn (int $i): mixed => $cells[$i] ?? null, $keep), $this->labels[$column], $cells[$column]];
                $numbers[] = $number;
            }
        }

        $labels = [...array_map(fn (int $i): string => $this->labels[$i], $keep), ucfirst($name), ucfirst($value)];
        $this->keys = [...array_map(static fn (int $i): string => $keys[$i], $keep), self::key($name), self::key($value)];
        $this->labels = $labels;

        if (count(array_unique($this->keys)) !== count($this->keys)) {
            throw new ExcelException("Choose other names than [{$name}] and [{$value}]: a column already has one.");
        }

        // One source row gives several: number them as they come.
        $this->rows = [];
        $next = 0;

        foreach ($result as $i => $cells) {
            $next = max($numbers[$i], $next + 1);
            $this->rows[$next] = $cells;
        }

        return $this;
    }

    /**
     * Match the file's headings to your field names, whatever their case or
     * spacing: ['name' => ['Full name', 'Nama'], 'qty' => ['Jumlah']].
     *
     * @param array<string, string|list<string>> $fields field => other headings it may have
     */
    public function fields(array $fields): static
    {
        $this->settle();
        /** @var list<string> $keys */
        $keys = $this->keys;

        foreach ($fields as $field => $aliases) {
            $wanted = array_map(self::loose(...), [$field, ...(array) $aliases]);
            $matches = array_keys(array_filter($keys, static fn (string $key): bool => in_array(self::loose($key), $wanted, true)));

            if (count($matches) > 1) {
                throw new ExcelException("Several columns match [{$field}].");
            }

            if ($matches !== []) {
                $keys[$matches[0]] = $field;
            }
        }

        $this->keys = array_values($keys);

        return $this;
    }

    /**
     * Leave rows listed by problems() out instead of refusing the file.
     */
    public function skipProblems(): static
    {
        $this->skip = true;

        return $this;
    }

    /**
     * @return list<string> the columns' names
     */
    public function columns(): array
    {
        $this->settle();

        return $this->keys ?? [];
    }

    /**
     * The rows that read well, numbers and dates converted.
     *
     * @return \Generator<int, array<string, mixed>> keyed by row number
     */
    public function rows(): \Generator
    {
        [$types, $problems] = $this->check();

        foreach ($this->rows as $number => $cells) {
            if (!isset($problems[$number])) {
                yield $number => $this->row($cells, $types);
            }
        }
    }

    /**
     * The first rows, to look at before saving anything.
     *
     * @return array<int, array<string, mixed>>
     */
    public function preview(int $count = 10): array
    {
        $preview = [];

        foreach ($this->rows() as $number => $row) {
            if (count($preview) >= $count) {
                break;
            }

            $preview[$number] = $row;
        }

        return $preview;
    }

    public function count(): int
    {
        return iterator_count($this->rows());
    }

    /**
     * What is wrong, per row number of the file.
     *
     * @return array<int, list<string>>
     */
    public function problems(): array
    {
        $problems = $this->check()[1] + $this->broken;
        ksort($problems);

        return $problems;
    }

    /**
     * A designed workbook with the tidied table.
     */
    public function workbook(string $sheet = 'Data'): Workbook
    {
        $this->refuseProblems();
        [$types] = $this->check();
        $columns = [];

        foreach ($this->columns() as $i => $key) {
            $columns[$key] = match ($types[$i]) {
                'number' => Column::auto($this->labels[$i]),
                'date' => Column::date($this->labels[$i]),
                default => Column::text($this->labels[$i]),
            };
        }

        return Excel::make()->sheet($sheet, iterator_to_array($this->rows(), false), $columns)->freezeHeader()->autoFilter();
    }

    /**
     * The tidied table with a PivotTable over it. See Workbook::pivot().
     *
     * @param string|list<string>   $rows
     * @param string|list<string>   $columns
     * @param string|list<string>   $sum
     * @param array<string, string> $values
     */
    public function pivot(string|array $rows, string|array $columns = [], string|array $sum = [], array $values = [], string $name = 'Pivot'): Workbook
    {
        $key = fn (string $column): string => $this->columns()[$this->position($column)];
        $figures = [];

        foreach ($values as $column => $function) {
            $figures[$key((string) $column)] = $function;
        }

        return $this->workbook()->pivot(
            array_map($key, array_values((array) $rows)),
            array_map($key, array_values((array) $columns)),
            array_map($key, array_values((array) $sum)),
            $figures,
            $name,
        );
    }

    /**
     * Validate every row without saving, to show before importing.
     *
     * @param array<string, string|list<string>> $rules      keyed by column
     * @param array<string, string>              $attributes column names used in messages
     *
     * @return array<int, list<string>> errors per row number, the first 100 rows
     */
    public function validate(array $rules, array $attributes = []): array
    {
        $errors = $this->skip ? [] : $this->problems();

        foreach ($this->rows() as $number => $row) {
            if (count($errors) >= 100) {
                break;
            }

            $validator = validator($row, $rules, [], $attributes);

            if ($validator->fails()) {
                $errors[$number] = array_merge(...array_values($validator->errors()->toArray()));
            }
        }

        ksort($errors);

        return array_slice($errors, 0, 100, true);
    }

    /**
     * Validate every row, then save them all, or none. With $batch above 0,
     * $save receives lists of up to that many rows, for one insert each;
     * otherwise one row at a time. Only validated columns are passed.
     *
     * @param array<string, string|list<string>> $rules
     * @param callable(array<array-key, mixed>): mixed $save
     * @param array<string, string>              $attributes
     */
    public function import(array $rules, callable $save, array $attributes = [], int $batch = 0): ImportResult
    {
        $errors = $this->validate($rules, $attributes);

        if ($errors !== []) {
            return new ImportResult(0, $errors);
        }

        $saved = 0;
        $run = function () use ($rules, $save, $attributes, $batch, &$saved): void {
            $pending = [];

            foreach ($this->rows() as $row) {
                $validated = validator($row, $rules, [], $attributes)->validated();
                $saved++;

                if ($batch <= 0) {
                    $save($validated);

                    continue;
                }

                $pending[] = $validated;

                if (count($pending) >= $batch) {
                    $save($pending);
                    $pending = [];
                }
            }

            if ($pending !== []) {
                $save($pending);
            }
        };

        if (class_exists(DB::class) && DB::getManager() !== null) {
            DB::transaction(static fn () => $run());
        } else {
            $run();
        }

        return new ImportResult($saved);
    }

    private function refuseProblems(): void
    {
        $problems = $this->skip ? [] : $this->problems();

        if ($problems === []) {
            return;
        }

        $first = [];

        foreach (array_slice($problems, 0, 3, true) as $number => $messages) {
            $first[] = "row {$number}: {$messages[0]}";
        }

        throw new ExcelException(count($problems) . ' rows have problems (' . implode('; ', $first) . '). Fix them, or call skipProblems().');
    }

    /**
     * What each column holds, and the rows that do not fit it.
     *
     * @return array{array<int, string>, array<int, list<string>>}
     */
    private function check(): array
    {
        $this->settle();
        $types = [];
        $problems = [];

        foreach (array_keys($this->keys ?? []) as $i) {
            [$filled, $numbers, $dates, $odd] = [0, 0, 0, []];

            foreach ($this->rows as $number => $cells) {
                $value = $cells[$i] ?? null;

                if ($value === null || $value === '') {
                    continue;
                }

                $filled++;
                $value = $this->convert($value);

                if (is_int($value) || is_float($value)) {
                    $numbers++;
                } elseif (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1) {
                    $dates++;
                } else {
                    $odd[$number] = $value;
                }
            }

            // Mostly one kind: the others are mistakes to point out.
            $types[$i] = $numbers * 2 > $filled ? 'number' : ($dates * 2 > $filled ? 'date' : 'text');

            if ($types[$i] === 'text') {
                continue;
            }

            foreach ($this->rows as $number => $cells) {
                $value = $this->convert($cells[$i] ?? null);
                $fits = $value === null || ($types[$i] === 'number'
                    ? is_int($value) || is_float($value)
                    : is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1);

                if (!$fits) {
                    $problems[$number][] = $this->labels[$i] . Locale::choose(
                        $types[$i] === 'number' ? ' bukan angka: ' : ' bukan tanggal: ',
                        $types[$i] === 'number' ? ' is not a number: ' : ' is not a date: ',
                    ) . self::show($value);
                }
            }
        }

        return [$types, $problems];
    }

    /**
     * @param list<mixed>        $cells
     * @param array<int, string> $types
     *
     * @return array<string, mixed>
     */
    private function row(array $cells, array $types): array
    {
        $row = [];

        foreach ($this->keys ?? [] as $i => $key) {
            $value = $cells[$i] ?? null;
            // Text columns stay as written, so codes are not turned into numbers.
            $row[$key] = $types[$i] === 'text' ? ($value === '' ? null : $value) : $this->convert($value);
        }

        return $row;
    }

    /**
     * A written number or date as a value: "1.500.000" or "24/12/2026" in "id",
     * "1,500,000" or "12/24/2026" in "en". Anything else stays as it is.
     */
    private function convert(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        $text = trim($value);

        if ($text === '') {
            return null;
        }

        [$thousands, $decimal] = $this->locale === 'id' ? ['\.', ','] : [',', '\.'];
        $plain = (string) preg_replace('/^(-?)\s*(?:Rp|IDR|\$|€|£)\.?\s*/iu', '$1', $text);

        // A leading zero marks a code or a phone number, not an amount.
        if (preg_match("/^-?(?:0|[1-9]\\d{0,2}(?:{$thousands}\\d{3})+|[1-9]\\d*)(?:{$decimal}\\d+)?$/", $plain) === 1) {
            $plain = str_replace($this->locale === 'id' ? ['.', ','] : ',', $this->locale === 'id' ? ['', '.'] : '', $plain);

            if (strlen(ltrim($plain, '-')) <= 15) {
                return str_contains($plain, '.') ? (float) $plain : (int) $plain;
            }
        }

        if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/', $text, $match) === 1) {
            [, $first, $second, $year] = $match;
            [$day, $month] = $this->locale === 'id' ? [$first, $second] : [$second, $first];

            if (checkdate((int) $month, (int) $day, (int) $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        return $text;
    }

    /**
     * Decide the heading of a file that is not being split.
     */
    private function settle(): void
    {
        if ($this->keys !== null) {
            return;
        }

        $first = $this->rows === [] ? [] : $this->rows[array_key_first($this->rows)];
        $headings = $this->headings ?? !$this->hasValues($first);
        $width = max([0, ...array_map('count', $this->rows)]);
        $this->name($headings ? $first : [], $width);

        if ($headings) {
            unset($this->rows[array_key_first($this->rows)]);
        }
    }

    /**
     * Decide the heading of a file about to be split. A first row without
     * numbers or dates is one when it repeats the new names, or when rows below
     * do have numbers or dates there; otherwise it is kept as data.
     *
     * @param \Closure(list<mixed>): list<mixed> $parts
     * @param list<string>                       $into
     */
    private function settleSplit(\Closure $parts, array $into): void
    {
        $first = $this->rows === [] ? [] : $this->rows[array_key_first($this->rows)];
        $headings = $this->headings;

        if ($headings === null) {
            $pieces = $parts($first);
            $same = array_map(self::loose(...), array_map('strval', $pieces)) === array_map(self::loose(...), $into);
            $below = false;

            foreach (array_slice($this->rows, 1, 20) as $cells) {
                $below = $below || $this->hasValues($parts($cells));
            }

            $headings = $same || (!$this->hasValues($pieces) && !$this->hasValues($first) && $below);
        }

        $this->name($headings ? $first : [], max([0, ...array_map('count', $this->rows)]));

        if ($headings) {
            unset($this->rows[array_key_first($this->rows)]);
        }
    }

    /**
     * @param list<mixed> $cells
     */
    private function hasValues(array $cells): bool
    {
        foreach ($cells as $cell) {
            $value = $this->convert($cell);

            if (is_int($value) || is_float($value) || (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<mixed> $headings
     */
    private function name(array $headings, int $width): void
    {
        $this->keys = [];
        $this->labels = [];

        for ($i = 0; $i < $width; $i++) {
            $label = trim((string) (is_scalar($headings[$i] ?? null) ? $headings[$i] : ''));
            $label = $label !== '' ? $label : Sheet::letters($i);
            $key = self::key($label);

            for ($n = 2; in_array($key, $this->keys, true); $n++) {
                $key = self::key($label) . "_{$n}";
            }

            $this->keys[] = $key;
            $this->labels[] = $label;
        }
    }

    /**
     * A column by its name, its heading, or its letter.
     */
    private function position(string $column): int
    {
        foreach ([$this->keys ?? [], $this->labels] as $names) {
            foreach ($names as $i => $name) {
                if (self::loose($name) === self::loose($column)) {
                    return $i;
                }
            }
        }

        if (preg_match('/^[A-Z]{1,3}$/', $column) === 1) {
            $index = 0;

            foreach (str_split($column) as $letter) {
                $index = $index * 26 + ord($letter) - 64;
            }

            if ($index <= max([0, ...array_map('count', $this->rows)])) {
                return $index - 1;
            }
        }

        throw new ExcelException("There is no column [{$column}].");
    }

    /**
     * @return non-empty-string
     */
    private function delimiter(int $at, int $count): string
    {
        $scores = array_fill_keys(self::DELIMITERS, 0);

        foreach (array_slice($this->rows, 0, 100) as $cells) {
            foreach (self::DELIMITERS as $delimiter) {
                $pieces = count(self::parts($cells[$at] ?? null, $delimiter));
                $scores[$delimiter] += ($count > 0 ? $pieces === $count : $pieces > 1) ? 1 : 0;
            }
        }

        // The first of equals wins, so ";" beats the comma of "1,5".
        $best = (string) array_search(max($scores), $scores, true) ?: ';';

        if (max($scores) === 0) {
            throw new ExcelException('No separator was recognised. Give it with "by".');
        }

        return $best;
    }

    /**
     * @param non-empty-string $by
     *
     * @return list<string>
     */
    private function partNames(int $at, string $by): array
    {
        $counts = array_count_values(array_map(static fn (array $cells): int => count(self::parts($cells[$at] ?? null, $by)), array_slice($this->rows, 0, 100)));
        arsort($counts);
        $letters = [];

        for ($i = 0; $i < (int) array_key_first($counts); $i++) {
            $letters[] = 'part_' . ($i + 1);
        }

        return $letters;
    }

    /**
     * @param non-empty-string $by
     *
     * @return list<mixed>
     */
    private static function parts(mixed $value, string $by): array
    {
        if (!is_string($value)) {
            return [$value];
        }

        $pieces = strlen($by) === 1 ? str_getcsv($value, $by, '"', '') : explode($by, $value);

        return array_map(static fn (?string $piece): string => trim((string) $piece), $pieces);
    }

    private static function key(string $name): string
    {
        return (string) preg_replace('/\s+/u', '_', mb_strtolower(trim($name), 'UTF-8'));
    }

    private static function loose(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name, 'UTF-8'));
    }

    private static function show(mixed $value): string
    {
        return '"' . mb_strimwidth(is_scalar($value) ? (string) $value : '', 0, 60, '…', 'UTF-8') . '"';
    }
}
