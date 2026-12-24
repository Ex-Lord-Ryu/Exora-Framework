<?php

declare(strict_types=1);

namespace Exora\Pdf\Engine;

use Exora\Pdf\Fonts;

/**
 * A built-in font or one of your own. Text is UTF-8. The built-in fonts only
 * have Western European characters; others show as "?".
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

    /**
     * @param string    $name the built-in font's name, or a key for yours
     * @param ?TrueType $file the font read from a .ttf, null for built-in ones
     */
    private function __construct(public readonly string $name, public readonly ?TrueType $file = null)
    {
    }

    public static function of(string $family, bool $bold = false, bool $italic = false): self
    {
        $names = self::FAMILIES[strtolower($family)] ?? null;

        if ($names !== null) {
            return new self($names[($bold ? 1 : 0) + ($italic ? 2 : 0)]);
        }

        $file = Fonts::face($family, $bold, $italic);

        return new self('ttf:' . spl_object_id($file), $file);
    }

    /**
     * Valid UTF-8 with plain line breaks and no control characters.
     */
    public static function clean(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", '    '], mb_scrub($text, 'UTF-8'));

        return (string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/', '', $text);
    }

    /**
     * The bytes a built-in font understands.
     */
    public static function western(string $text): string
    {
        return (string) mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }

    /**
     * Width in points at this size.
     */
    public function width(string $text, float $size): float
    {
        $total = 0;

        if ($this->file !== null) {
            foreach (mb_str_split($text, 1, 'UTF-8') as $character) {
                $total += $this->file->width($this->file->glyph((int) mb_ord($character, 'UTF-8')));
            }

            return $total * $size / 1000;
        }

        if (str_starts_with($this->name, 'Courier')) {
            return mb_strlen($text, 'UTF-8') * 0.6 * $size;
        }

        // The slanted Helveticas are as wide as the upright ones.
        $widths = FontData::WIDTHS[str_replace(['-BoldOblique', '-Oblique'], ['-Bold', ''], $this->name)];
        $text = self::western($text);

        for ($i = 0, $length = strlen($text); $i < $length; $i++) {
            $total += $widths[ord($text[$i]) - 32] ?? 0;
        }

        return $total * $size / 1000;
    }

    /**
     * Break text into lines no wider than $width points. A word that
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

                while (mb_strlen($word, 'UTF-8') > 1 && $this->width($word, $size) > $width) {
                    $length = mb_strlen($word, 'UTF-8');
                    $cut = 1;

                    while ($cut < $length - 1 && $this->width(mb_substr($word, 0, $cut + 1, 'UTF-8'), $size) <= $width) {
                        $cut++;
                    }

                    $lines[] = mb_substr($word, 0, $cut, 'UTF-8');
                    $word = mb_substr($word, $cut, null, 'UTF-8');
                }

                $line = $word;
            }

            $lines[] = $line;
        }

        return $lines;
    }
}
