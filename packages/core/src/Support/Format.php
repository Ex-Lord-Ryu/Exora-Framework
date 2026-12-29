<?php

declare(strict_types=1);

namespace Exora\Core\Support;

/**
 * Numbers and dates the way people of the current locale write them. For
 * showing only: forms and the database keep the plain form.
 */
class Format
{
    private const MONTHS = [
        'id' => ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
        'en' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
    ];

    /**
     * 27500000 becomes "27.500.000" ("27,500,000" in English). Without
     * $decimals, two are shown only when there is a fraction. Empty stays empty.
     */
    public static function number(mixed $value, ?int $decimals = null): string
    {
        if (!is_numeric($value)) {
            return is_scalar($value) ? (string) $value : '';
        }

        $number = (float) $value;
        $decimals ??= floor($number) === $number ? 0 : 2;
        [$point, $thousands] = Locale::choose('id', 'en') === 'id' ? [',', '.'] : ['.', ','];

        return number_format($number, $decimals, $point, $thousands);
    }

    /**
     * An amount with its sign: "Rp 27.500.000", "$1,250.00", "€ 1.250,00" in
     * Indonesian. Without $currency, that of the application (APP_CURRENCY).
     * Empty stays empty; nothing is converted.
     */
    public static function money(mixed $value, ?string $currency = null): string
    {
        if (!is_numeric($value)) {
            return is_scalar($value) ? (string) $value : '';
        }

        $currency = strtoupper($currency ?? Currency::current());
        $decimals = Currency::decimals($currency);

        // A fraction is not rounded away where none is usual, as with rupiah.
        if ($decimals === 0 && $currency === 'IDR' && floor((float) $value) !== (float) $value) {
            $decimals = 2;
        }

        $sign = Currency::symbol($currency);
        $number = self::number(abs((float) $value), $decimals);
        // Letters are set apart from the number, a lone sign is not.
        $space = preg_match('/\pL$/u', $sign) === 1 ? ' ' : '';

        return ((float) $value < 0 && trim($number, '0.,') !== '' ? '-' : '') . $sign . $space . $number;
    }

    /**
     * "19 Nov 2026", with the hour and minute when $time is true. A value that
     * is no date is returned as it is.
     */
    public static function date(mixed $value, bool $time = false): string
    {
        if ($value instanceof \DateTimeInterface) {
            $value = $value->format('Y-m-d H:i:s');
        }

        if (!is_string($value) || $value === '') {
            return '';
        }

        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return $value;
        }

        $month = self::MONTHS[Locale::choose('id', 'en')][(int) $date->format('n') - 1];

        return $date->format('j') . " {$month} " . $date->format('Y') . ($time ? $date->format(', H:i') : '');
    }
}
