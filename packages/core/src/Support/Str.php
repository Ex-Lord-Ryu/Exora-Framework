<?php

declare(strict_types=1);

namespace Exora\Core\Support;

final class Str
{
    public static function studly(string $value): string
    {
        $value = ucwords(str_replace(['-', '_'], ' ', $value));

        return str_replace(' ', '', $value);
    }

    public static function camel(string $value): string
    {
        return lcfirst(self::studly($value));
    }

    public static function snake(string $value, string $delimiter = '_'): string
    {
        $value = preg_replace('/\s+/u', '', ucwords($value)) ?? $value;

        return strtolower(preg_replace('/(.)(?=[A-Z])/u', '$1' . $delimiter, $value) ?? $value);
    }

    public static function kebab(string $value): string
    {
        return self::snake($value, '-');
    }

    public static function plural(string $value): string
    {
        if ($value === '') {
            return $value;
        }

        // Words that end in "s" and are still singular.
        if (preg_match('/(ss|status|campus|virus|bonus|alias|bus|gas|lens|atlas|canvas)$/i', $value) === 1) {
            return $value . 'es';
        }

        if (preg_match('/(analysis|basis|crisis)$/i', $value) === 1) {
            return substr($value, 0, -2) . 'es';
        }

        if (str_ends_with($value, 's')) {
            return $value;
        }

        if (str_ends_with($value, 'y') && !preg_match('/[aeiou]y$/i', $value)) {
            return substr($value, 0, -1) . 'ies';
        }

        return preg_match('/(x|z|ch|sh)$/i', $value) === 1 ? $value . 'es' : $value . 's';
    }

    public static function singular(string $value): string
    {
        if (preg_match('/(ss|status|campus|virus|bonus|alias|bus|gas|lens|atlas|canvas|analysis|basis|crisis)$/i', $value) === 1) {
            return $value;
        }

        if (preg_match('/(analys|bas|cris)es$/i', $value) === 1) {
            return substr($value, 0, -2) . 'is';
        }

        if (str_ends_with($value, 'ies')) {
            return substr($value, 0, -3) . 'y';
        }

        // "addresses" and "boxes" lose "es"; "houses" and "caches" only "s".
        if (preg_match('/(sses|(status|campus|virus|bonus|alias|bus|gas|lens|atlas|canvas)es|xes|[^a]ches|shes)$/i', $value) === 1) {
            return substr($value, 0, -2);
        }

        return str_ends_with($value, 's') ? substr($value, 0, -1) : $value;
    }

    public static function random(int $length = 16): string
    {
        $length = max(1, $length);
        $bytes = max(1, (int) ceil($length / 2));

        return substr(bin2hex(random_bytes($bytes)), 0, $length);
    }
}
