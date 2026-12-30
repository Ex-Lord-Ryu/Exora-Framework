<?php

declare(strict_types=1);

namespace Exora\Core\Env;

use Exora\Core\Support\Arr;

/**
 * Parses .env files into an array (no side effects) and exposes values
 * through env(). Values are only read from real environment variables
 * or from the parsed file; there is no global mutable repository besides
 * the static store in this class for the env() helper.
 */
final class Dotenv
{
    /** @var array<string, string|bool|null> */
    private static array $values = [];

    /**
     * Parse a .env string into an associative array.
     *
     * @return array<string, mixed>
     */
    public static function parse(string $content): array
    {
        $result = [];
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (str_starts_with($line, 'export ')) {
                $line = substr($line, 7);
            }

            $pos = strpos($line, '=');
            if ($pos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));

            if ($key === '') {
                continue;
            }

            // Quotes say "this is text", also for true and null.
            $quoted = str_starts_with($value, '"') || str_starts_with($value, "'");
            $result[$key] = $quoted ? self::parseValue($value) : self::normalize(self::parseValue($value));
        }

        return $result;
    }

    /**
     * Load a .env file once; existing real environment variables win.
     */
    public static function load(string $path): bool
    {
        if (!is_file($path)) {
            return false;
        }

        $content = file_get_contents($path);
        if ($content === false) {
            return false;
        }

        foreach (self::parse($content) as $key => $value) {
            if (!array_key_exists($key, $_ENV) && getenv($key) === false) {
                self::set($key, $value);
            }
        }

        return true;
    }

    public static function set(string $key, mixed $value): void
    {
        self::$values[$key] = $value;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $_ENV)) {
            return $_ENV[$key];
        }

        $env = getenv($key);
        if ($env !== false) {
            return self::normalize(self::parseValue((string) $env));
        }

        if (array_key_exists($key, self::$values)) {
            return self::$values[$key];
        }

        return $default instanceof \Closure ? $default() : $default;
    }

    public static function forget(string $key): void
    {
        unset(self::$values[$key]);
    }

    /**
     * Reset the static store (useful for tests).
     */
    public static function clear(): void
    {
        self::$values = [];
    }

    private static function parseValue(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $first = $value[0];
        $last = $value[strlen($value) - 1];

        // KEY="value" # comment
        if (preg_match('/^("(?:\\\\.|[^"\\\\])*"|\'[^\']*\')\s+#/', $value, $match) === 1) {
            $value = $match[1];
            $last = $first;
        }

        // Quoted values: unescape and strip trailing inline comments after the quote.
        if (($first === '"' || $first === "'") && $last === $first) {
            $inner = substr($value, 1, -1);

            return $first === '"' ? stripcslashes($inner) : $inner;
        }

        // Unquoted value with an inline comment: "foo # comment"
        $hash = strpos($value, ' #');
        if ($hash !== false) {
            $value = substr($value, 0, $hash);
        }

        return trim($value);
    }

    private static function normalize(string $value): string|bool|null
    {
        $lower = strtolower($value);

        return match ($lower) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            'empty', '(empty)' => '',
            default => $value,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        return Arr::only(self::$values, array_keys(self::$values));
    }
}
