<?php

declare(strict_types=1);

namespace Exora\Console\Lang;

use Exora\Console\Support\StrictTypes;
use Exora\Pdf\Wording;
use Exora\Validation\Validator;

/**
 * The texts an application can show, and its lang/*.php files.
 */
class Catalog
{
    private const FOLDERS = ['app', 'bootstrap', 'database', 'resources', 'routes'];

    public function __construct(private readonly string $basePath)
    {
    }

    /**
     * Every literal line passed to __(), plus the framework's validation
     * messages and PDF wording when it does not ship them in this language. Lines built from
     * variables cannot be found.
     *
     * @return list<string>
     */
    public function keys(string $locale): array
    {
        $keys = [];

        foreach (self::FOLDERS as $folder) {
            foreach ($this->files($this->basePath . '/' . $folder) as $file) {
                $code = (string) file_get_contents($file);

                // $rows->links() writes these words itself.
                if (str_contains($code, '->links()')) {
                    array_push($keys, 'Previous', 'Next', 'Pages');
                }

                preg_match_all('/(?<![\w>:$])__\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\$]|\\\\.)*)")/s', $code, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $keys[] = isset($match[2])
                        ? stripcslashes($match[2])
                        : str_replace(["\\'", '\\\\'], ["'", '\\'], $match[1] ?? '');
                }
            }
        }

        if (class_exists(Validator::class) && !Validator::ships($locale)) {
            $keys = [...$keys, ...array_values(Validator::loadLanguage('en'))];

        }

        // Documents have their own Indonesian and English.
        if (class_exists(Wording::class) && preg_match('/^(id|en)([_-]|$)/i', $locale) !== 1) {
            $keys = [...$keys, ...array_keys(Wording::INDONESIAN)];
        }

        return array_values(array_unique(array_filter($keys, static fn (string $key): bool => $key !== '')));
    }

    /**
     * @return list<string>
     */
    public function locales(): array
    {
        $files = glob($this->basePath . '/lang/*.php') ?: [];

        return array_map(static fn (string $file): string => basename($file, '.php'), $files);
    }

    public function path(string $locale): string
    {
        return $this->basePath . '/lang/' . $locale . '.php';
    }

    /**
     * @return array<string, string>
     */
    public function read(string $locale): array
    {
        $path = $this->path($locale);
        $lines = is_file($path) ? require $path : [];

        return is_array($lines) ? array_map(static fn (mixed $line): string => (string) $line, $lines) : [];
    }

    /**
     * @param array<string, string> $lines
     */
    public function write(string $locale, array $lines): void
    {
        $path = $this->path($locale);

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }

        $body = '';

        foreach ($lines as $key => $line) {
            $body .= '    ' . var_export((string) $key, true) . ' => ' . var_export($line, true) . ",\n";
        }

        $header = StrictTypes::apply("<?php\n\ndeclare(strict_types=1);\n\n// English text => " . $locale . ". An empty value shows the English text.\nreturn [\n");
        file_put_contents($path, $header . $body . "];\n");
    }

    /**
     * Add the lines a file does not have yet, keeping everything already there.
     *
     * @return int how many were added
     */
    public function sync(string $locale): int
    {
        $lines = $this->read($locale);
        $added = 0;

        foreach ($this->keys($locale) as $key) {
            if (!array_key_exists($key, $lines)) {
                $lines[$key] = $locale === 'en' ? $key : '';
                $added++;
            }
        }

        if ($added > 0 || !is_file($this->path($locale))) {
            $this->write($locale, $lines);
        }

        return $added;
    }

    /**
     * @return iterable<string>
     */
    private function files(string $folder): iterable
    {
        if (!is_dir($folder)) {
            return;
        }

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                yield $file->getPathname();
            }
        }
    }
}
