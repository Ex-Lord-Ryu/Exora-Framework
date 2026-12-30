<?php

declare(strict_types=1);

namespace Exora\Core\Support;

/**
 * Replace a file that other requests are reading, so that none of them sees
 * half of it.
 */
final class AtomicFile
{
    /**
     * @param int|null $mode permissions of the file, when not the default
     */
    public static function write(string $file, string $contents, ?int $mode = null): bool
    {
        $temporary = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (@file_put_contents($temporary, $contents) !== strlen($contents)) {
            @unlink($temporary);

            return false;
        }

        if ($mode !== null) {
            @chmod($temporary, $mode);
        }

        if (@rename($temporary, $file)) {
            return true;
        }

        // Windows cannot rename over a file while it is open: wait and try again.
        usleep(1000);

        if (@rename($temporary, $file)) {
            return true;
        }

        @unlink($temporary);

        // Still open. Write into it instead, under the lock read() waits for.
        return is_file($file) && @file_put_contents($file, $contents, LOCK_EX) === strlen($contents);
    }

    /**
     * The contents, or null when the file cannot be read.
     */
    public static function read(string $file): ?string
    {
        $handle = is_file($file) ? @fopen($file, 'rb') : false;

        if ($handle === false) {
            return null;
        }

        try {
            flock($handle, LOCK_SH);
            $contents = stream_get_contents($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        return $contents === false ? null : $contents;
    }
}
