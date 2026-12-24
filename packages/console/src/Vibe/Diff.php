<?php

declare(strict_types=1);

namespace Exora\Console\Vibe;

/**
 * A unified diff for the developer to judge before anything is written.
 */
class Diff
{
    private const CONTEXT = 3;

    /**
     * @return list<string> lines starting with "@@", "+", "-" or " "
     */
    public static function lines(string $before, string $after): array
    {
        $old = self::split($before);
        $new = self::split($after);
        $start = 0;

        while ($start < count($old) && $start < count($new) && $old[$start] === $new[$start]) {
            $start++;
        }

        $end = 0;

        while ($end < count($old) - $start && $end < count($new) - $start && $old[count($old) - 1 - $end] === $new[count($new) - 1 - $end]) {
            $end++;
        }

        $same = static fn (string $line): string => " {$line}";

        return self::hunks([
            ...array_map($same, array_slice($old, 0, $start)),
            ...self::middle(array_slice($old, $start, count($old) - $start - $end), array_slice($new, $start, count($new) - $start - $end)),
            ...array_map($same, array_slice($old, count($old) - $end)),
        ]);
    }

    /**
     * Text from a model or a file, made harmless for a terminal: nothing may
     * move the cursor or reorder what the developer is approving.
     */
    public static function visible(string $text): string
    {
        return (string) preg_replace_callback(
            '/[\x00-\x08\x0B-\x1F\x7F]|\p{Cf}|\x{2028}|\x{2029}/u',
            static fn (array $match): string => '\\u{' . strtoupper(dechex((int) mb_ord($match[0], 'UTF-8'))) . '}',
            mb_scrub($text, 'UTF-8'),
        );
    }

    /**
     * @return list<string>
     */
    private static function split(string $text): array
    {
        if ($text === '') {
            return [];
        }

        return explode("\n", (string) preg_replace('/\r?\n$/', '', str_replace("\r\n", "\n", $text)));
    }

    /**
     * @param list<string> $old
     * @param list<string> $new
     *
     * @return list<string>
     */
    private static function middle(array $old, array $new): array
    {
        $n = count($old);
        $m = count($new);

        // Too large to match up: show all of one, then all of the other.
        if ($n === 0 || $m === 0 || $n * $m > 2_000_000) {
            return [
                ...array_map(static fn (string $line): string => "-{$line}", $old),
                ...array_map(static fn (string $line): string => "+{$line}", $new),
            ];
        }

        // Longest common subsequence of the lines.
        $length = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));

        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $length[$i][$j] = $old[$i] === $new[$j] ? $length[$i + 1][$j + 1] + 1 : max($length[$i + 1][$j], $length[$i][$j + 1]);
            }
        }

        $result = [];

        for ($i = 0, $j = 0; $i < $n || $j < $m;) {
            if ($i < $n && $j < $m && $old[$i] === $new[$j]) {
                $result[] = " {$old[$i]}";
                $i++;
                $j++;
            } elseif ($i < $n && ($j === $m || $length[$i + 1][$j] >= $length[$i][$j + 1])) {
                $result[] = "-{$old[$i]}";
                $i++;
            } else {
                $result[] = "+{$new[$j]}";
                $j++;
            }
        }

        return $result;
    }

    /**
     * @param list<string> $all
     *
     * @return list<string> only the changes, each with a little around it
     */
    private static function hunks(array $all): array
    {
        $keep = [];

        foreach ($all as $i => $line) {
            if ($line[0] !== ' ') {
                for ($k = max(0, $i - self::CONTEXT); $k <= min(count($all) - 1, $i + self::CONTEXT); $k++) {
                    $keep[$k] = true;
                }
            }
        }

        $result = [];
        $old = 0;
        $new = 0;
        $previous = -2;

        foreach ($all as $i => $line) {
            if (isset($keep[$i])) {
                if ($i !== $previous + 1) {
                    $result[] = '@@ -' . ($old + 1) . ' +' . ($new + 1) . ' @@';
                }

                $result[] = $line;
                $previous = $i;
            }

            $old += $line[0] === '+' ? 0 : 1;
            $new += $line[0] === '-' ? 0 : 1;
        }

        return $result;
    }
}
