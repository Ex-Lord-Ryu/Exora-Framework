<?php

declare(strict_types=1);

namespace Exora\Core\Config;

use RuntimeException;

class ConfigCache
{
    /**
     * Load all PHP files from a config directory into one array, keyed by
     * file basename. Each file must return an array.
     *
     * @return array<string, mixed>
     */
    public function loadDirectory(string $directory): array
    {
        if (!is_dir($directory)) {
            throw new RuntimeException("Config directory [{$directory}] does not exist.");
        }

        $items = [];
        $files = glob(rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . '*.php') ?: [];
        sort($files);

        foreach ($files as $file) {
            $key = pathinfo($file, PATHINFO_FILENAME);
            $data = require $file;

            if (!is_array($data)) {
                throw new RuntimeException("Config file [{$file}] must return an array.");
            }

            $items[$key] = $data;
        }

        return $items;
    }

    /**
     * Write the merged config into a single PHP file that returns the array.
     *
     * @param array<string, mixed> $config
     */
    public function write(string $path, array $config): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Unable to create directory [{$dir}].");
        }

        $export = var_export($config, true);
        $content = "<?php\n\ndeclare(strict_types=1);\n\nreturn " . $export . ";\n";

        if (file_put_contents($path, $content, LOCK_EX) === false) {
            throw new RuntimeException("Unable to write config cache [{$path}].");
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function read(string $path): array
    {
        if (!is_file($path)) {
            throw new RuntimeException("Config cache [{$path}] does not exist.");
        }

        $data = require $path;

        if (!is_array($data)) {
            throw new RuntimeException("Config cache [{$path}] is corrupted.");
        }

        return $data;
    }

    public function exists(string $path): bool
    {
        return is_file($path);
    }
}
