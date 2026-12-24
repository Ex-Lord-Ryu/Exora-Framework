<?php

declare(strict_types=1);

namespace Exora\Storage;

/**
 * @internal
 */
final class Path
{
    /**
     * With forward slashes; refused when it could point outside its disk.
     */
    public static function clean(string $path): string
    {
        $normalized = str_replace('\\', '/', $path);
        $parts = explode('/', $normalized);

        if (
            $normalized === '' || str_starts_with($normalized, '/')
            || str_contains($normalized, "\0") || str_contains($normalized, ':')
            || in_array('..', $parts, true) || in_array('.', $parts, true)
        ) {
            throw new StorageException('Invalid storage path.');
        }

        return $normalized;
    }
}
