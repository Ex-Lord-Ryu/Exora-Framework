<?php

declare(strict_types=1);

namespace Exora\Pdf\Engine;

use Exora\Pdf\PdfException;

/**
 * Reads a .ttf font: which glyph draws which character, how wide it is, and a
 * copy holding only the glyphs a document uses.
 *
 * @internal
 */
final class TrueType
{
    /** Tables a PDF reader needs to draw glyphs; the rest are left out. */
    private const KEPT = ['cvt ', 'fpgm', 'glyf', 'head', 'hhea', 'hmtx', 'loca', 'maxp', 'prep'];

    /** @var array<string, array{int, int}> tag => offset, length */
    private array $tables = [];

    /** @var array<int, int> character => glyph */
    private array $glyphs = [];

    /** @var list<int> where each glyph starts in "glyf", plus the end */
    private array $locations = [];

    private int $unitsPerEm;

    private int $metrics;

    public readonly string $name;

    private function __construct(private readonly string $data, string $path)
    {
        $version = substr($data, 0, 4);

        if ($version !== "\x00\x01\x00\x00" && $version !== 'true') {
            throw new PdfException("Only TrueType (.ttf) fonts work; this is not one: {$path}. OpenType with PostScript outlines (.otf) and collections (.ttc) are not supported.");
        }

        for ($i = 0, $count = $this->u16(4); $i < $count; $i++) {
            $entry = 12 + $i * 16;
            $this->tables[substr($data, $entry, 4)] = [$this->u32($entry + 8), $this->u32($entry + 12)];
        }

        foreach (['head', 'hhea', 'hmtx', 'maxp', 'loca', 'glyf', 'cmap'] as $tag) {
            if (!isset($this->tables[$tag]) || array_sum($this->tables[$tag]) > strlen($data)) {
                throw new PdfException("This font is damaged or incomplete (table \"{$tag}\"): {$path}");
            }
        }

        // fsType 2 alone means the owner forbids embedding.
        if (isset($this->tables['OS/2']) && ($this->u16($this->tables['OS/2'][0] + 8) & 0x000F) === 0x0002) {
            throw new PdfException("This font's licence does not allow embedding it: {$path}");
        }

        $head = $this->tables['head'][0];
        $this->unitsPerEm = max(16, $this->u16($head + 18));
        $this->metrics = max(1, $this->u16($this->tables['hhea'][0] + 34));
        $this->readLocations($this->u16($head + 50) === 1);
        $this->readCharacters($path);
        $this->name = $this->postScriptName($path);
    }

    public static function load(string $path): self
    {
        if (!is_file($path)) {
            throw new PdfException("Font file not found: {$path}");
        }

        return new self((string) file_get_contents($path), $path);
    }

    /**
     * The glyph for a character; 0, an empty box, when the font lacks it.
     */
    public function glyph(int $character): int
    {
        return $this->glyphs[$character] ?? 0;
    }

    /**
     * Width of a glyph in 1/1000 of the font size.
     */
    public function width(int $glyph): int
    {
        // Glyphs past the last entry share its width.
        $entry = min($glyph, $this->metrics - 1);

        return (int) round($this->u16($this->tables['hmtx'][0] + $entry * 4) * 1000 / $this->unitsPerEm);
    }

    /**
     * Values for the PDF font descriptor, in 1/1000 of the font size.
     *
     * @return array{box: list<int>, ascent: int, descent: int, capHeight: int, italicAngle: float, flags: int}
     */
    public function descriptor(): array
    {
        $head = $this->tables['head'][0];
        $hhea = $this->tables['hhea'][0];
        $scale = fn (int $value): int => (int) round($value * 1000 / $this->unitsPerEm);
        [$capHeight, $angle, $fixed] = [$scale($this->s16($hhea + 4)), 0.0, false];

        if (isset($this->tables['OS/2']) && $this->u16($this->tables['OS/2'][0]) >= 2) {
            $capHeight = $scale($this->s16($this->tables['OS/2'][0] + 88));
        }

        if (isset($this->tables['post'])) {
            $post = $this->tables['post'][0];
            $angle = $this->s16($post + 4) + $this->u16($post + 6) / 65536;
            $fixed = $this->u32($post + 12) !== 0;
        }

        return [
            'box' => array_map(fn (int $at): int => $scale($this->s16($head + $at)), [36, 38, 40, 42]),
            'ascent' => $scale($this->s16($hhea + 4)),
            'descent' => $scale($this->s16($hhea + 6)),
            'capHeight' => $capHeight,
            'italicAngle' => $angle,
            // Symbolic, so readers use the glyphs as they are.
            'flags' => 4 | ($fixed ? 1 : 0) | ($angle !== 0.0 ? 64 : 0),
        ];
    }

    /**
     * A smaller font with the same glyph numbers: unused glyphs are emptied.
     *
     * @param list<int> $glyphs
     */
    public function subset(array $glyphs): string
    {
        $wanted = [];
        $queue = [0, ...$glyphs];
        $last = count($this->locations) - 1;
        $glyf = $this->tables['glyf'][0];

        while ($queue !== []) {
            $glyph = array_pop($queue);

            if ($glyph < 0 || $glyph >= $last || isset($wanted[$glyph])) {
                continue;
            }

            $wanted[$glyph] = true;
            [$start, $end] = [$glyf + $this->locations[$glyph], $glyf + $this->locations[$glyph + 1]];

            // A composite glyph (such as "é") is built from other glyphs.
            if ($end - $start < 10 || $this->s16($start) >= 0) {
                continue;
            }

            $at = $start + 10;

            do {
                $flags = $this->u16($at);
                $queue[] = $this->u16($at + 2);
                $at += 4 + (($flags & 0x0001) !== 0 ? 4 : 2);
                $at += match (true) {
                    ($flags & 0x0008) !== 0 => 2,
                    ($flags & 0x0040) !== 0 => 4,
                    ($flags & 0x0080) !== 0 => 8,
                    default => 0,
                };
            } while (($flags & 0x0020) !== 0 && $at < $end);
        }

        [$outlines, $locations] = ['', ''];

        for ($glyph = 0; $glyph < $last; $glyph++) {
            $locations .= pack('N', strlen($outlines));

            if (isset($wanted[$glyph])) {
                $outlines .= substr($this->data, $glyf + $this->locations[$glyph], $this->locations[$glyph + 1] - $this->locations[$glyph]);
                $outlines .= str_repeat("\0", (4 - strlen($outlines) % 4) % 4);
            }
        }

        $locations .= pack('N', strlen($outlines));
        $tables = [];

        foreach (self::KEPT as $tag) {
            if (isset($this->tables[$tag])) {
                $tables[$tag] = substr($this->data, ...$this->tables[$tag]);
            }
        }

        $tables['glyf'] = $outlines;
        $tables['loca'] = $locations;
        // Long offsets in "loca", and the checksum adjustment cleared.
        $tables['head'] = substr_replace(substr_replace(substr($this->data, ...$this->tables['head']), pack('n', 1), 50, 2), "\0\0\0\0", 8, 4);

        return self::assemble($tables);
    }

    /**
     * @param array<string, string> $tables in tag order
     */
    private static function assemble(array $tables): string
    {
        ksort($tables, SORT_STRING);
        $count = count($tables);
        $power = (int) floor(log($count, 2));
        $font = "\x00\x01\x00\x00" . pack('nnnn', $count, (2 ** $power) * 16, $power, $count * 16 - (2 ** $power) * 16);
        $offset = 12 + $count * 16;
        [$body, $head] = ['', 0];

        foreach ($tables as $tag => $table) {
            $padded = $table . str_repeat("\0", (4 - strlen($table) % 4) % 4);
            $font .= $tag . pack('NNN', self::checksum($padded), $offset, strlen($table));
            $head = $tag === 'head' ? $offset : $head;
            $offset += strlen($padded);
            $body .= $padded;
        }

        $font .= $body;
        $adjustment = (0xB1B0AFBA - self::checksum($font)) & 0xFFFFFFFF;

        return substr_replace($font, pack('N', $adjustment), $head + 8, 4);
    }

    private static function checksum(string $data): int
    {
        $sum = 0;

        foreach (str_split($data, 4096) as $chunk) {
            /** @var array<int, int> $words */
            $words = unpack('N*', str_pad($chunk, (int) (ceil(strlen($chunk) / 4) * 4), "\0"));
            $sum = ($sum + array_sum($words)) & 0xFFFFFFFF;
        }

        return $sum;
    }

    private function readLocations(bool $long): void
    {
        $count = $this->u16($this->tables['maxp'][0] + 4);
        $loca = $this->tables['loca'][0];

        for ($i = 0; $i <= $count; $i++) {
            $this->locations[] = $long ? $this->u32($loca + $i * 4) : $this->u16($loca + $i * 2) * 2;
        }
    }

    private function readCharacters(string $path): void
    {
        $cmap = $this->tables['cmap'][0];
        $best = [];

        for ($i = 0, $count = $this->u16($cmap + 2); $i < $count; $i++) {
            $platform = $this->u16($cmap + 4 + $i * 8);
            $encoding = $this->u16($cmap + 6 + $i * 8);
            $table = $cmap + $this->u32($cmap + 8 + $i * 8);
            $format = $this->u16($table);

            // Unicode tables only; format 12 reaches every character.
            if (($platform === 0 || ($platform === 3 && ($encoding === 1 || $encoding === 10))) && ($format === 4 || $format === 12)) {
                $best[$format] = $table;
            }
        }

        if (isset($best[12])) {
            $table = $best[12];

            for ($i = 0, $groups = $this->u32($table + 12); $i < $groups; $i++) {
                [$first, $last, $glyph] = [$this->u32($table + 16 + $i * 12), $this->u32($table + 20 + $i * 12), $this->u32($table + 24 + $i * 12)];

                for ($code = $first; $code <= min($last, 0x10FFFF); $code++) {
                    $this->glyphs[$code] = $glyph + $code - $first;
                }
            }

            return;
        }

        if (!isset($best[4])) {
            throw new PdfException("This font has no Unicode character table: {$path}");
        }

        $table = $best[4];
        $segments = intdiv($this->u16($table + 6), 2);
        $ends = $table + 14;
        $starts = $ends + $segments * 2 + 2;
        $deltas = $starts + $segments * 2;
        $ranges = $deltas + $segments * 2;

        for ($i = 0; $i < $segments; $i++) {
            [$first, $last] = [$this->u16($starts + $i * 2), $this->u16($ends + $i * 2)];
            [$delta, $range] = [$this->u16($deltas + $i * 2), $this->u16($ranges + $i * 2)];

            for ($code = $first; $code <= $last && $code < 0xFFFF; $code++) {
                $glyph = $range === 0 ? $code : $this->u16($ranges + $i * 2 + $range + ($code - $first) * 2);
                $glyph = $range !== 0 && $glyph === 0 ? 0 : ($glyph + $delta) & 0xFFFF;

                if ($glyph !== 0) {
                    $this->glyphs[$code] = $glyph;
                }
            }
        }
    }

    private function postScriptName(string $path): string
    {
        $found = '';

        if (isset($this->tables['name'])) {
            $table = $this->tables['name'][0];
            $strings = $table + $this->u16($table + 4);

            for ($i = 0, $count = $this->u16($table + 2); $i < $count && $found === ''; $i++) {
                $record = $table + 6 + $i * 12;

                if ($this->u16($record + 6) === 6) {
                    $value = substr($this->data, $strings + $this->u16($record + 10), $this->u16($record + 8));
                    // Windows names are UTF-16; PostScript names are ASCII.
                    $found = str_replace("\0", '', $value);
                }
            }
        }

        $found = (string) preg_replace('/[^A-Za-z0-9-]/', '', $found !== '' ? $found : pathinfo($path, PATHINFO_FILENAME));

        return $found !== '' ? $found : 'Font';
    }

    private function u16(int $at): int
    {
        return ((ord($this->data[$at] ?? "\0")) << 8) | ord($this->data[$at + 1] ?? "\0");
    }

    private function s16(int $at): int
    {
        $value = $this->u16($at);

        return $value >= 0x8000 ? $value - 0x10000 : $value;
    }

    private function u32(int $at): int
    {
        return ($this->u16($at) << 16) | $this->u16($at + 2);
    }
}
