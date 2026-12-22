<?php

declare(strict_types=1);

namespace Exora\Console\Support;

use RuntimeException;

class FileWriter
{
    public static function write(string $path, string $content): void
    {
        $dir = dirname($path);

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Unable to create directory [{$dir}].");
        }

        if (file_put_contents($path, $content) === false) {
            throw new RuntimeException("Unable to write file [{$path}].");
        }
    }
}
