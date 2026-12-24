<?php

declare(strict_types=1);

namespace Exora\Pdf\Engine;

use Exora\Pdf\PdfException;

/**
 * The Code 128 barcode: printable ASCII, with long runs of digits packed two
 * to a symbol.
 *
 * @internal
 */
final class Code128
{
    /** Bar and space widths of symbols 0 to 106; the last one is the stop. */
    private const PATTERNS = '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 '
        . '221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 '
        . '221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 '
        . '212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 '
        . '231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 '
        . '231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 '
        . '314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 '
        . '112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 '
        . '111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 '
        . '214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 '
        . '114131 311141 411131 211412 211214 211232 2331112';

    /**
     * @return list<int> widths in modules, alternating bar and space, starting
     *                   and ending with a bar
     */
    public static function widths(string $text): array
    {
        if ($text === '' || preg_match('/^[\x20-\x7E]+$/', $text) !== 1) {
            throw new PdfException('A barcode holds printable ASCII characters only.');
        }

        if (strlen($text) >= 4 && strlen($text) % 2 === 0 && ctype_digit($text)) {
            $symbols = [105, ...array_map('intval', str_split($text, 2))];
        } else {
            $symbols = [104, ...array_map(static fn (string $char): int => ord($char) - 32, str_split($text))];
        }

        $checksum = $symbols[0];

        foreach (array_slice($symbols, 1) as $i => $value) {
            $checksum += ($i + 1) * $value;
        }

        array_push($symbols, $checksum % 103, 106);
        $patterns = explode(' ', self::PATTERNS);
        $widths = [];

        foreach ($symbols as $symbol) {
            array_push($widths, ...array_map('intval', str_split($patterns[$symbol])));
        }

        return $widths;
    }
}
