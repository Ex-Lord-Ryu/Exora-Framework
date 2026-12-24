<?php

declare(strict_types=1);

namespace Exora\Pdf;

use Exora\Core\Support\Locale;

/**
 * Numbers and money written the way the reader's language writes them.
 */
final class Format
{
    private const SYMBOLS = ['IDR' => "Rp\u{A0}", 'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'JPY' => '¥'];

    public static function number(int|float|string $value, int $decimals = 0): string
    {
        // Indonesian writes 1.234,50; English writes 1,234.50.
        return number_format((float) $value, $decimals, Locale::choose(',', '.'), Locale::choose('.', ','));
    }

    /**
     * "24 Desember 2026" or "24 December 2026". Text that is not a date is
     * returned as it is.
     */
    public static function date(mixed $value): string
    {
        if (!$value instanceof \DateTimeInterface) {
            $text = is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
            $time = preg_match('/^\d{4}-\d{2}-\d{2}/', $text) === 1 ? strtotime($text) : false;

            if ($time === false) {
                return $text;
            }

            $value = (new \DateTimeImmutable())->setTimestamp($time);
        }

        return $value->format('j') . ' ' . Wording::get($value->format('F')) . ' ' . $value->format('Y');
    }

    /**
     * The date, followed by the time when the value has one.
     */
    public static function dateTime(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return self::date($value) . ' ' . $value->format('H:i');
        }

        $text = is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
        $time = preg_match('/^\d{4}-\d{2}-\d{2}[ T](\d{2}:\d{2})/', $text, $match) === 1 ? ' ' . $match[1] : '';

        return self::date($text) . $time;
    }

    /**
     * "Rp 1.500.000", "$1,500.00", "SGD 1,500.00". Rupiah and yen have no
     * cents unless asked for. The space does not break, so a table never
     * puts "Rp" on a line of its own.
     */
    public static function money(int|float|string $value, string $currency = 'IDR', ?int $decimals = null): string
    {
        $currency = strtoupper($currency);
        $decimals ??= in_array($currency, ['IDR', 'JPY'], true) ? 0 : 2;
        $number = self::number(abs((float) $value), $decimals);
        $sign = (float) $value < 0 && trim($number, '0.,') !== '' ? '-' : '';

        return $sign . (self::SYMBOLS[$currency] ?? $currency . "\u{A0}") . $number;
    }
}
