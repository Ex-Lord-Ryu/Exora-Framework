<?php

declare(strict_types=1);

namespace Exora\Core\Support;

final class Arr
{
    /**
     * @param array<mixed> $array
     */
    public static function get(array $array, string|int|null $key, mixed $default = null): mixed
    {
        if ($key === null) {
            return $array;
        }

        if (array_key_exists($key, $array)) {
            return $array[$key];
        }

        foreach (explode('.', (string) $key) as $segment) {
            if (!is_array($array) || !array_key_exists($segment, $array)) {
                return $default instanceof \Closure ? $default() : $default;
            }

            $array = $array[$segment];
        }

        return $array;
    }

    /**
     * @param array<mixed> $array
     */
    public static function has(array $array, string|int|null $key): bool
    {
        if ($key === null || $array === []) {
            return false;
        }

        if (array_key_exists($key, $array)) {
            return true;
        }

        foreach (explode('.', (string) $key) as $segment) {
            if (!is_array($array) || !array_key_exists($segment, $array)) {
                return false;
            }

            $array = $array[$segment];
        }

        return true;
    }

    /**
     * @param array<mixed> $array
     */
    public static function set(array &$array, string|int|null $key, mixed $value): void
    {
        if ($key === null) {
            $array = $value;

            return;
        }

        $keys = explode('.', (string) $key);
        $last = count($keys) - 1;
        $target = &$array;

        foreach ($keys as $i => $segment) {
            if ($i === $last) {
                $target[$segment] = $value;

                break;
            }

            if (!isset($target[$segment]) || !is_array($target[$segment])) {
                $target[$segment] = [];
            }

            $target = &$target[$segment];
        }
    }

    /**
     * @param array<mixed> $array
     */
    public static function forget(array &$array, string|int $key): void
    {
        $keys = explode('.', (string) $key);
        $target = &$array;

        while (count($keys) > 1) {
            $segment = array_shift($keys);

            if (!isset($target[$segment]) || !is_array($target[$segment])) {
                return;
            }

            $target = &$target[$segment];
        }

        unset($target[array_shift($keys) ?? '']);
    }

    /**
     * @param array<mixed> $array
     * @param list<string> $keys
     * @return array<mixed>
     */
    public static function only(array $array, array $keys): array
    {
        $result = [];

        foreach ($keys as $key) {
            if (array_key_exists($key, $array)) {
                $result[$key] = $array[$key];
            }
        }

        return $result;
    }

    /**
     * @param array<mixed> $array
     * @param list<string> $keys
     * @return array<mixed>
     */
    public static function except(array $array, array $keys): array
    {
        foreach ($keys as $key) {
            unset($array[$key]);
        }

        return $array;
    }

    /**
     * @param array<mixed> $array
     */
    public static function isList(array $array): bool
    {
        return array_is_list($array);
    }
}
