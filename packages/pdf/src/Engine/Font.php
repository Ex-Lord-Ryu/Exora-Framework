<?php

declare(strict_types=1);

namespace Exora\Pdf\Engine;

use Exora\Pdf\PdfException;

/**
 * One of the fonts every PDF reader has. Text is handled as Windows-1252, so
 * characters outside Western European languages show as "?".
 *
 * @internal
 */
final class Font
{
    private const FAMILIES = [
        'helvetica' => ['Helvetica', 'Helvetica-Bold', 'Helvetica-Oblique', 'Helvetica-BoldOblique'],
        'times' => ['Times-Roman', 'Times-Bold', 'Times-Italic', 'Times-BoldItalic'],
        'courier' => ['Courier', 'Courier-Bold', 'Courier-Oblique', 'Courier-BoldOblique'],
    ];

    private function __construct(public readonly string $name)
    {
    }

    public static function of(string $family, bool $bold = false, bool $italic = false): self
    {
        $names = self::FAMILIES[strtolower($family)]
            ?? throw new PdfException("Unknown font [{$family}]. Use helvetica, times, or courier.");

        return new self($names[($bold ? 1 : 0) + ($italic ? 2 : 0)]);
    }

    public static function encode(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", '    '], $text);
        $text = (string) mb_convert_encoding($text, 'Windows-1252', 'UTF-8');

        return (string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/', '', $text);
    }

    /**
     * Width in points of encoded text at this size.
     */
    public function width(string $text, float $size): float
    {
        if (str_starts_with($this->name, 'Courier')) {
            return strlen($text) * 0.6 * $size;
        }

        // The slanted Helveticas are as wide as the upright ones.
        $widths = FontData::WIDTHS[str_replace(['-BoldOblique', '-Oblique'], ['-Bold', ''], $this->name)];
        $total = 0;

        for ($i = 0, $length = strlen($text); $i < $length; $i++) {
            $total += $widths[ord($text[$i]) - 32] ?? 0;
        }

        return $total * $size / 1000;
    }

    /**
     * Break encoded text into lines no wider than $width points. A word that
     * does not fit on a line of its own is cut.
     *
     * @return non-empty-list<string>
     */
    public function wrap(string $text, float $size, float $width): array
    {
        $lines = [];

        foreach (explode("\n", $text) as $paragraph) {
            $line = '';

            foreach (explode(' ', $paragraph) as $i => $word) {
                $candidate = $i === 0 ? $word : $line . ' ' . $word;

                if ($this->width($candidate, $size) <= $width) {
                    $line = $candidate;

                    continue;
                }

                if ($line !== '') {
                    $lines[] = $line;
                }

                while (strlen($word) > 1 && $this->width($word, $size) > $width) {
                    $cut = 1;

                    while ($cut < strlen($word) - 1 && $this->width(substr($word, 0, $cut + 1), $size) <= $width) {
                        $cut++;
                    }

                    $lines[] = substr($word, 0, $cut);
                    $word = substr($word, $cut);
                }

                $line = $word;
            }

            $lines[] = $line;
        }

        return $lines;
    }
}
