<?php

declare(strict_types=1);

namespace Exora\Pdf;

use Exora\Core\Support\Locale;

/**
 * Amounts written out, for receipts: "Terbilang" in Indonesian, "amount in
 * words" in English.
 */
final class Words
{
    /** Currency => [Indonesian, English singular, English plural]. */
    private const CURRENCIES = [
        'IDR' => ['rupiah', 'rupiah', 'rupiah'],
        'USD' => ['dolar Amerika', 'US dollar', 'US dollars'],
        'EUR' => ['euro', 'euro', 'euros'],
        'SGD' => ['dolar Singapura', 'Singapore dollar', 'Singapore dollars'],
        'MYR' => ['ringgit', 'ringgit', 'ringgit'],
        'JPY' => ['yen', 'yen', 'yen'],
    ];

    /**
     * Whether the application's language is one Words can spell.
     */
    public static function supported(): bool
    {
        return preg_match('/^(id|en)([_-]|$)/i', Locale::current()) === 1;
    }

    /**
     * "Satu juta lima ratus ribu rupiah" or "One million five hundred
     * thousand rupiah", following the application's language.
     *
     * @param ?string $language "id" or "en"; the application's when null
     */
    public static function amount(int|float|string $value, string $currency = 'IDR', ?string $language = null): string
    {
        $indonesian = str_starts_with(strtolower($language ?? Locale::current()), 'id');
        $currency = strtoupper($currency);
        $whole = in_array($currency, ['IDR', 'JPY'], true);
        $hundredths = (int) round(abs((float) $value) * ($whole ? 1 : 100));
        [$units, $cents] = $whole ? [$hundredths, 0] : [intdiv($hundredths, 100), $hundredths % 100];
        [$local, $one, $many] = self::CURRENCIES[$currency] ?? [$currency, $currency, $currency];
        $spell = static fn (int $number): string => $indonesian ? self::indonesian($number) : self::english($number);
        $text = $spell($units) . ' ' . ($indonesian ? $local : ($units === 1 ? $one : $many));

        if ($cents > 0) {
            $text .= $indonesian
                ? ' ' . $spell($cents) . ' sen'
                : ' and ' . $spell($cents) . ($cents === 1 ? ' cent' : ' cents');
        }

        if ((float) $value < 0 && $hundredths > 0) {
            $text = 'minus ' . $text;
        }

        return ucfirst($text);
    }

    public static function indonesian(int $number): string
    {
        $small = ['nol', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
        $rest = static fn (int $value): string => $value === 0 ? '' : ' ' . self::indonesian($value);

        return match (true) {
            $number < 0 => 'minus ' . self::indonesian(-$number),
            $number < 12 => $small[$number],
            $number < 20 => $small[$number - 10] . ' belas',
            $number < 100 => $small[intdiv($number, 10)] . ' puluh' . $rest($number % 10),
            $number < 200 => 'seratus' . $rest($number - 100),
            $number < 1000 => $small[intdiv($number, 100)] . ' ratus' . $rest($number % 100),
            $number < 2000 => 'seribu' . $rest($number - 1000),
            $number < 1_000_000 => self::indonesian(intdiv($number, 1000)) . ' ribu' . $rest($number % 1000),
            $number < 1_000_000_000 => self::indonesian(intdiv($number, 1_000_000)) . ' juta' . $rest($number % 1_000_000),
            $number < 1_000_000_000_000 => self::indonesian(intdiv($number, 1_000_000_000)) . ' miliar' . $rest($number % 1_000_000_000),
            default => self::indonesian(intdiv($number, 1_000_000_000_000)) . ' triliun' . $rest($number % 1_000_000_000_000),
        };
    }

    public static function english(int $number): string
    {
        $small = [
            'zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven',
            'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen',
        ];
        $tens = [2 => 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
        $rest = static fn (int $value): string => $value === 0 ? '' : ' ' . self::english($value);

        return match (true) {
            $number < 0 => 'minus ' . self::english(-$number),
            $number < 20 => $small[$number],
            $number < 100 => $tens[intdiv($number, 10)] . ($number % 10 === 0 ? '' : '-' . $small[$number % 10]),
            $number < 1000 => $small[intdiv($number, 100)] . ' hundred' . $rest($number % 100),
            $number < 1_000_000 => self::english(intdiv($number, 1000)) . ' thousand' . $rest($number % 1000),
            $number < 1_000_000_000 => self::english(intdiv($number, 1_000_000)) . ' million' . $rest($number % 1_000_000),
            $number < 1_000_000_000_000 => self::english(intdiv($number, 1_000_000_000)) . ' billion' . $rest($number % 1_000_000_000),
            default => self::english(intdiv($number, 1_000_000_000_000)) . ' trillion' . $rest($number % 1_000_000_000_000),
        };
    }
}
