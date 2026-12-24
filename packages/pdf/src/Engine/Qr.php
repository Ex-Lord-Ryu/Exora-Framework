<?php

declare(strict_types=1);

namespace Exora\Pdf\Engine;

use Exora\Pdf\PdfException;

/**
 * A QR code (ISO/IEC 18004), byte mode. Error correction M, or L when the
 * data only fits that way.
 *
 * @internal
 */
final class Qr
{
    /** Error correction codewords per block, by version 1 to 40. */
    private const ECC = [
        'M' => [10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
        'L' => [7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
    ];

    /** Number of blocks, by version. */
    private const BLOCKS = [
        'M' => [1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
        'L' => [1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
    ];

    /** @var array<int, array<int, bool>> [y][x], true is dark */
    private array $modules = [];

    /** @var array<int, array<int, bool>> modules that are not data */
    private array $reserved = [];

    private int $size;

    private function __construct(private readonly int $version, private readonly string $level)
    {
        $this->size = $version * 4 + 17;

        for ($y = 0; $y < $this->size; $y++) {
            $this->modules[$y] = array_fill(0, $this->size, false);
            $this->reserved[$y] = array_fill(0, $this->size, false);
        }
    }

    /**
     * @return array<int, array<int, bool>> rows of modules, without the quiet zone
     */
    public static function matrix(string $data): array
    {
        foreach (['M', 'L'] as $level) {
            for ($version = 1; $version <= 40; $version++) {
                $bits = 4 + ($version < 10 ? 8 : 16) + strlen($data) * 8;

                if ($bits <= self::capacity($version, $level) * 8) {
                    $qr = new self($version, $level);
                    $qr->drawPatterns();
                    $qr->drawData($qr->codewords($data));
                    $qr->applyBestMask();

                    return $qr->modules;
                }
            }
        }

        throw new PdfException('This text is too long for a QR code (about 2900 bytes at most).');
    }

    private static function rawModules(int $version): int
    {
        $result = (16 * $version + 128) * $version + 64;

        if ($version >= 2) {
            $align = intdiv($version, 7) + 2;
            $result -= (25 * $align - 10) * $align - 55;
            $result -= $version >= 7 ? 36 : 0;
        }

        return $result;
    }

    private static function capacity(int $version, string $level): int
    {
        return intdiv(self::rawModules($version), 8) - self::ECC[$level][$version - 1] * self::BLOCKS[$level][$version - 1];
    }

    /**
     * Data padded to capacity, split into blocks, each with its Reed-Solomon
     * bytes, then interleaved.
     *
     * @return list<int>
     */
    private function codewords(string $data): array
    {
        $capacity = self::capacity($this->version, $this->level);
        $bits = '0100' . str_pad(decbin(strlen($data)), $this->version < 10 ? 8 : 16, '0', STR_PAD_LEFT);

        for ($i = 0, $length = strlen($data); $i < $length; $i++) {
            $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }

        $bits .= str_repeat('0', min(4, $capacity * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $bytes = array_map(static fn (string $byte): int => (int) bindec($byte), str_split($bits, 8));

        for ($pad = 0xEC; count($bytes) < $capacity; $pad ^= 0xEC ^ 0x11) {
            $bytes[] = $pad;
        }

        $count = self::BLOCKS[$this->level][$this->version - 1];
        $ecc = self::ECC[$this->level][$this->version - 1];
        $raw = intdiv(self::rawModules($this->version), 8);
        $short = $count - $raw % $count;
        $shortData = intdiv($raw, $count) - $ecc;
        $divisor = self::divisor($ecc);
        [$blocks, $checks, $offset] = [[], [], 0];

        for ($i = 0; $i < $count; $i++) {
            $length = $shortData + ($i < $short ? 0 : 1);
            $block = array_slice($bytes, $offset, $length);
            $offset += $length;
            $blocks[] = $block;
            $checks[] = self::remainder($block, $divisor);
        }

        $result = [];

        for ($i = 0; $i <= $shortData; $i++) {
            foreach ($blocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }

        for ($i = 0; $i < $ecc; $i++) {
            foreach ($checks as $check) {
                $result[] = $check[$i];
            }
        }

        return $result;
    }

    /**
     * Multiplication in GF(2^8) modulo x^8 + x^4 + x^3 + x^2 + 1.
     */
    private static function multiply(int $x, int $y): int
    {
        $z = 0;

        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }

    /**
     * @return list<int>
     */
    private static function divisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;

        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::multiply($result[$j], $root) ^ ($result[$j + 1] ?? 0);
            }

            $root = self::multiply($root, 2);
        }

        return array_values($result);
    }

    /**
     * @param list<int> $data
     * @param list<int> $divisor
     *
     * @return list<int>
     */
    private static function remainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);

        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;

            foreach ($divisor as $i => $coefficient) {
                $result[$i] ^= self::multiply($coefficient, $factor);
            }
        }

        return array_values($result);
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->reserved[$y][$x] = true;
    }

    private function drawPatterns(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }

        // Finder patterns with their white border.
        foreach ([[3, 3], [$this->size - 4, 3], [3, $this->size - 4]] as [$x, $y]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    if ($x + $dx >= 0 && $x + $dx < $this->size && $y + $dy >= 0 && $y + $dy < $this->size) {
                        $distance = max(abs($dx), abs($dy));
                        $this->set($x + $dx, $y + $dy, $distance !== 2 && $distance !== 4);
                    }
                }
            }
        }

        $positions = $this->alignmentPositions();
        $last = count($positions) - 1;

        foreach ($positions as $i => $x) {
            foreach ($positions as $j => $y) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }

                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($x + $dx, $y + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }

        $this->drawFormat(0);
        $this->drawVersion();
    }

    /**
     * @return list<int>
     */
    private function alignmentPositions(): array
    {
        if ($this->version === 1) {
            return [];
        }

        $count = intdiv($this->version, 7) + 2;
        $step = $this->version === 32 ? 26 : intdiv($this->version * 4 + $count * 2 + 1, $count * 2 - 2) * 2;
        $result = [6];

        for ($i = 0, $position = $this->size - 7; $i < $count - 1; $i++, $position -= $step) {
            array_splice($result, 1, 0, [$position]);
        }

        return $result;
    }

    private function drawFormat(int $mask): void
    {
        $data = ($this->level === 'L' ? 1 : 0) << 3 | $mask;
        $remainder = $data;

        for ($i = 0; $i < 10; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 9) * 0x537);
        }

        $bits = ($data << 10 | $remainder) ^ 0x5412;
        $bit = static fn (int $i): bool => (($bits >> $i) & 1) === 1;

        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $bit($i));
        }

        $this->set(8, 7, $bit(6));
        $this->set(8, 8, $bit(7));
        $this->set(7, 8, $bit(8));

        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $bit($i));
        }

        for ($i = 0; $i < 8; $i++) {
            $this->set($this->size - 1 - $i, 8, $bit($i));
        }

        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $this->size - 15 + $i, $bit($i));
        }

        $this->set(8, $this->size - 8, true);
    }

    private function drawVersion(): void
    {
        if ($this->version < 7) {
            return;
        }

        $remainder = $this->version;

        for ($i = 0; $i < 12; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 11) * 0x1F25);
        }

        $bits = $this->version << 12 | $remainder;

        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) === 1;
            [$a, $b] = [$this->size - 11 + $i % 3, intdiv($i, 3)];
            $this->set($a, $b, $dark);
            $this->set($b, $a, $dark);
        }
    }

    /**
     * Fill the free modules two columns at a time, from the bottom right,
     * going up and down.
     *
     * @param list<int> $codewords
     */
    private function drawData(array $codewords): void
    {
        $i = 0;
        $total = count($codewords) * 8;

        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }

            for ($vertical = 0; $vertical < $this->size; $vertical++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $y = (($right + 1) & 2) === 0 ? $this->size - 1 - $vertical : $vertical;

                    if (!$this->reserved[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (($codewords[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };

                if ($invert && !$this->reserved[$y][$x]) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    private function applyBestMask(): void
    {
        [$best, $lowest] = [0, PHP_INT_MAX];

        for ($mask = 0; $mask < 8; $mask++) {
            $this->applyMask($mask);
            $this->drawFormat($mask);
            $penalty = $this->penalty();

            if ($penalty < $lowest) {
                [$best, $lowest] = [$mask, $penalty];
            }

            // Applying the same mask again removes it.
            $this->applyMask($mask);
        }

        $this->applyMask($best);
        $this->drawFormat($best);
    }

    /**
     * How hard the pattern is for a scanner; lower is better.
     */
    private function penalty(): int
    {
        $lines = [];
        $dark = 0;

        for ($i = 0; $i < $this->size; $i++) {
            [$row, $column] = ['', ''];

            for ($j = 0; $j < $this->size; $j++) {
                $row .= $this->modules[$i][$j] ? '1' : '0';
                $column .= $this->modules[$j][$i] ? '1' : '0';
            }

            $lines[] = $row;
            $lines[] = $column;
            $dark += substr_count($row, '1');
        }

        $result = 0;

        foreach ($lines as $line) {
            // Runs of five or more of one colour.
            preg_match_all('/0{5,}|1{5,}/', $line, $runs);

            foreach ($runs[0] as $run) {
                $result += strlen($run) - 2;
            }

            // Shapes that look like a finder pattern.
            $result += 40 * (int) preg_match_all('/(?=00001011101|10111010000)/', $line);
        }

        // Two by two blocks of one colour.
        for ($y = 0; $y < $this->size - 1; $y++) {
            for ($x = 0; $x < $this->size - 1; $x++) {
                $colour = $this->modules[$y][$x];

                if ($colour === $this->modules[$y][$x + 1] && $colour === $this->modules[$y + 1][$x] && $colour === $this->modules[$y + 1][$x + 1]) {
                    $result += 3;
                }
            }
        }

        // Far from half dark.
        return $result + intdiv(abs($dark * 20 - $this->size ** 2 * 10), $this->size ** 2) * 10;
    }
}
