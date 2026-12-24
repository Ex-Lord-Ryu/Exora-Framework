<?php

declare(strict_types=1);

namespace Exora\Excel;

/**
 * What one column holds and how it looks:
 *
 *   ['date' => Column::date('Date'), 'total' => Column::money('Total', 'IDR')]
 */
final class Column
{
    private const MONEY = [
        'IDR' => '"Rp" #,##0;-"Rp" #,##0',
        'JPY' => '"¥" #,##0;-"¥" #,##0',
        'USD' => '"$"#,##0.00;-"$"#,##0.00',
        'EUR' => '"€"#,##0.00;-"€"#,##0.00',
        'GBP' => '"£"#,##0.00;-"£"#,##0.00',
    ];

    private ?float $width = null;

    private ?string $align = null;

    private bool $wrap = false;

    private bool $bold = false;

    private bool $italic = false;

    private string $color = '';

    private string $background = '';

    private function __construct(
        public readonly string $label,
        private readonly string $type,
        private readonly string $format = '',
    ) {
    }

    /**
     * Kept as text, so codes and phone numbers keep their leading zeros.
     */
    public static function text(string $label): self
    {
        return new self($label, 'text');
    }

    /**
     * Whatever each value is: numbers as numbers, text as text.
     */
    public static function auto(string $label): self
    {
        return new self($label, 'auto');
    }

    public static function number(string $label, int $decimals = 0): self
    {
        return new self($label, 'number', '#,##0' . self::decimals($decimals));
    }

    public static function money(string $label, string $currency = 'IDR'): self
    {
        $currency = strtoupper($currency);
        $code = preg_replace('/[^A-Z]/', '', $currency);

        return new self($label, 'number', self::MONEY[$currency] ?? "\"{$code}\" #,##0.00;-\"{$code}\" #,##0.00");
    }

    /**
     * For fractions: 0.11 shows as 11%.
     */
    public static function percent(string $label, int $decimals = 0): self
    {
        return new self($label, 'number', '0' . self::decimals($decimals) . '%');
    }

    public static function date(string $label, string $format = 'dd-mm-yyyy'): self
    {
        return new self($label, 'date', $format);
    }

    public static function dateTime(string $label): self
    {
        return new self($label, 'date', 'dd-mm-yyyy hh:mm');
    }

    /**
     * In characters. Left out, the column fits what is in it.
     */
    public function width(float $characters): self
    {
        $this->width = $characters;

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
     * Break long text onto more lines.
     */
    public function wrap(): self
    {
        $this->wrap = true;

        return $this;
    }

    public function bold(): self
    {
        $this->bold = true;

        return $this;
    }

    public function italic(): self
    {
        $this->italic = true;

        return $this;
    }

    public function color(string $hex): self
    {
        $this->color = $hex;

        return $this;
    }

    public function background(string $hex): self
    {
        $this->background = $hex;

        return $this;
    }

    /**
     * @internal
     */
    public function type(): string
    {
        return $this->type;
    }

    /**
     * @internal
     *
     * @return array{format: string, align: ?string, wrap: bool, bold: bool, italic: bool, color: string, fill: string}
     */
    public function style(): array
    {
        return [
            'format' => $this->format,
            'align' => $this->align,
            'wrap' => $this->wrap,
            'bold' => $this->bold,
            'italic' => $this->italic,
            'color' => $this->color,
            'fill' => $this->background,
        ];
    }

    /**
     * @internal
     */
    public function fixedWidth(): ?float
    {
        return $this->width;
    }

    private static function decimals(int $decimals): string
    {
        return $decimals > 0 ? '.' . str_repeat('0', min(10, $decimals)) : '';
    }
}
