<?php

declare(strict_types=1);

namespace Exora\Pdf;

/**
 * A kind of document, filled with data:
 *
 *   Pdf::template(new Invoice($data))->download('invoice.pdf');
 *
 * Make your own with "php exora make:pdf MonthlyStatement", or extend one of
 * the ready-made ones and change a part of it.
 *
 * Data every template understands: "company" (the letterhead), "title",
 * "labels" (English label => your wording), "notes", "signatures", "stamp".
 */
abstract class Template
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(protected array $data = [])
    {
    }

    abstract public function build(Document $pdf): void;

    /**
     * @return string|array{int|float, int|float}
     */
    public function paper(): string|array
    {
        return 'A4';
    }

    public function orientation(): string
    {
        return 'portrait';
    }

    protected function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    protected function text(string $key): string
    {
        $value = $this->data[$key] ?? '';

        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }

    /**
     * @throws PdfException when the data lacks it
     */
    protected function required(string $key): mixed
    {
        $value = $this->data[$key] ?? null;

        if ($value === null || $value === '' || $value === []) {
            throw new PdfException(static::class . " needs \"{$key}\" in its data.");
        }

        return $value;
    }

    /**
     * A list of arrays; models and other objects are turned into arrays.
     *
     * @return list<array<array-key, mixed>>
     */
    protected function rows(string $key): array
    {
        $rows = $this->required($key);

        if (!is_iterable($rows)) {
            throw new PdfException(static::class . ": \"{$key}\" must be a list.");
        }

        $result = [];

        foreach ($rows as $row) {
            $result[] = match (true) {
                is_array($row) => $row,
                is_object($row) && method_exists($row, 'toArray') => (array) $row->toArray(),
                is_object($row) => get_object_vars($row),
                default => throw new PdfException(static::class . ": every line of \"{$key}\" must be an array or an object."),
            };
        }

        return $result;
    }

    protected function number(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        // "1.500.000" or "Rp 1500" must not print as 0 or 1.5.
        if (!is_numeric($value) || (is_string($value) && preg_match('/^-?\d{1,3}\.\d{3}$/', $value) === 1)) {
            throw new PdfException(static::class . ': ' . (is_scalar($value) ? "[{$value}]" : get_debug_type($value)) . ' is not a plain number. Pass 1500000, without separators or currency.');
        }

        return (float) $value;
    }

    protected function currency(): string
    {
        return $this->text('currency') ?: 'IDR';
    }

    protected function money(mixed $value): string
    {
        return Format::money($this->number($value), $this->currency());
    }

    /**
     * A label in the application's language, unless "labels" replaces it.
     */
    protected function label(string $english): string
    {
        $labels = $this->get('labels');

        return is_array($labels) && isset($labels[$english]) ? (string) $labels[$english] : Wording::get($english);
    }

    /**
     * Letterhead, title, and stamp.
     */
    protected function start(Document $pdf, string $title): void
    {
        $title = $this->text('title') ?: $this->label($title);
        $company = $this->get('company');

        if (is_array($company) && $company !== []) {
            /** @var array{name?: string, address?: string|list<string>, phone?: string, email?: string, logo?: string} $company */
            $pdf->header($company);
        }

        if ($this->text('stamp') !== '') {
            $pdf->stamp($this->text('stamp'));
        }

        $pdf->metadata(trim($title . ' ' . $this->text('number')))->title($title);
    }

    /**
     * Labels and values, leaving out what is empty.
     *
     * @param array<string, mixed> $items English label => value
     */
    protected function details(Content $content, array $items, string $align = 'left'): void
    {
        $lines = [];

        foreach ($items as $label => $value) {
            if ($value !== null && $value !== '' && (is_scalar($value) || $value instanceof \Stringable)) {
                $lines[$this->label($label)] = (string) $value;
            }
        }

        if ($lines !== []) {
            $content->info($lines, $align);
        }
    }

    /**
     * Who the document is for: a name, or ['name', 'address', 'phone', 'email'].
     */
    protected function party(Content $content, string $label, mixed $party): void
    {
        $party = is_array($party) ? $party : ['name' => $party];
        $name = (string) ($party['name'] ?? '');

        if ($name === '') {
            return;
        }

        $rest = implode("\n", array_filter([...array_values((array) ($party['address'] ?? [])), $party['phone'] ?? '', $party['email'] ?? '']));
        $label = $this->label($label);
        $content->group(static function (Content $lines) use ($label, $name, $rest): void {
            $lines->text($label, color: 'muted')->text($name, bold: true);

            if ($rest !== '') {
                $lines->text($rest);
            }
        });
    }

    /**
     * The amount written out, in the languages that can be spelled.
     */
    protected function words(Content $content, float $amount): void
    {
        if (Words::supported()) {
            $content->text($this->label('Amount in words') . ': ' . Words::amount($amount, $this->currency()), italic: true);
        }
    }

    protected function notes(Content $content): void
    {
        if ($this->text('notes') !== '') {
            $content->heading($this->label('Notes'))->text($this->text('notes'));
        }
    }

    /**
     * "signatures" in the data replaces the template's own.
     *
     * @param array<array-key, string> $default
     */
    protected function sign(Content $content, array $default): void
    {
        $people = $this->get('signatures', $default);

        if (is_array($people) && $people !== []) {
            /** @var array<array-key, string> $people */
            $content->signatures($people);
        }
    }
}
