<?php

declare(strict_types=1);

namespace Exora\Pdf;

/**
 * How one table column reads.
 *
 *   ['name' => 'Item', 'qty' => Column::number('Qty'), 'price' => Column::money('Price')]
 */
final class Column
{
    private ?\Closure $formatter = null;

    private float|string|null $width = null;

    private function __construct(
        public readonly string $label,
        private string $align = 'left',
    ) {
    }

    public static function text(string $label): self
    {
        return new self($label);
    }

    public static function number(string $label, int $decimals = 0): self
    {
        $column = new self($label, 'right');
        $column->formatter = static fn (mixed $value): mixed => is_numeric($value) ? Format::number($value, $decimals) : $value;

        return $column;
    }

    public static function money(string $label, string $currency = 'IDR', ?int $decimals = null): self
    {
        $column = new self($label, 'right');
        $column->formatter = static fn (mixed $value): mixed => is_numeric($value) ? Format::money($value, $currency, $decimals) : $value;

        return $column;
    }

    /**
     * @param string $format as for date(); accepts date strings and objects
     */
    public static function date(string $label, string $format = 'd-m-Y'): self
    {
        $column = new self($label);
        $column->formatter = static function (mixed $value) use ($format): mixed {
            if ($value instanceof \DateTimeInterface) {
                return $value->format($format);
            }

            $time = is_string($value) && $value !== '' ? strtotime($value) : false;

            return $time === false ? $value : date($format, $time);
        };

        return $column;
    }

    /**
     * Millimetres, or a share of the table such as "30%". Left out, the column
     * is sized from what is in it.
     */
    public function width(float|string $width): self
    {
        $this->width = $width;

        return $this;
    }

    /**
     * "left", "center", or "right".
     */
    public function align(string $align): self
    {
        $this->align = $align;

        return $this;
    }

    /**
     * Write the cell yourself: fn (mixed $value, mixed $row): string.
     */
    public function format(\Closure $formatter): self
    {
        $this->formatter = $formatter;

        return $this;
    }

    public function alignment(): string
    {
        return $this->align;
    }

    public function fixedWidth(): float|string|null
    {
        return $this->width;
    }

    public function render(mixed $value, mixed $row): string
    {
        $value = $this->formatter === null ? $value : ($this->formatter)($value, $row);

        return match (true) {
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \DateTimeInterface => $value->format('d-m-Y'),
            is_scalar($value) || $value instanceof \Stringable => (string) $value,
            default => '',
        };
    }
}
