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
        if ($value === '' || str_ends_with($value, 's')) {
            return $value;
        }

        if (str_ends_with($value, 'y') && !preg_match('/[aeiou]y$/i', $value)) {
            return substr($value, 0, -1) . 'ies';
        }

        if (preg_match('/(s|x|z|ch|sh)$/i', $value)) {
            return $value . 'es';
        }

        return $value . 's';
    }

    public static function singular(string $value): string
    {
        if (str_ends_with($value, 'ies')) {
            return substr($value, 0, -3) . 'y';
        }

        if (preg_match('/(ses|xes|zes|ches|shes)$/i', $value)) {
            return substr($value, 0, -2);
        }

        if (str_ends_with($value, 's') && !str_ends_with($value, 'ss')) {
            return substr($value, 0, -1);
        }

        return $value;
    }

    public static function random(int $length = 16): string
    {
        $length = max(1, $length);
        $bytes = max(1, (int) ceil($length / 2));

        return substr(bin2hex(random_bytes($bytes)), 0, $length);
    }
}
