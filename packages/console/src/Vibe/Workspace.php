<?php

declare(strict_types=1);

namespace Exora\Console\Vibe;

use Exora\Console\Mcp\Redactor;

/**
 * The project as the assistant of "php exora vibe" sees it. Reading is limited
 * to the project's own files; changes are only collected here, and reach the
 * disk when apply() is called.
 */
class Workspace
{
    private const DOCS = 'vendor/exora/exora/packages/console/resources/docs/';

    private const DENIED_FIRST = ['vendor', 'node_modules', 'storage'];

    private const DENIED_PREFIX = ['bootstrap/cache', 'public/storage'];

    private const DENIED_FILES = '/^(auth\.json|.*\.(sqlite\d?(-\w+)?|pem|key))$/i';

    private const MAX_BYTES = 200_000;

    /** @var array<string, array{before: ?string, after: ?string}> */
    private array $changes = [];

    public function __construct(private readonly string $base, private readonly Redactor $redactor)
    {
    }

    /**
     * The path as used from here on, or a refusal.
     */
    public function path(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = (string) preg_replace('#^(\./)+#', '', $path);
        $segments = explode('/', $path);

        foreach ($segments as $segment) {
            // Windows reads "name." and "name " as "name", "NAME~1" as a long
            // name, and "file:stream" as part of a file.
            if ($segment === '' || str_ends_with($segment, '.') || str_ends_with($segment, ' ')
                || preg_match('/[\x00-\x1F:*?"<>|]|~\d/', $segment) === 1
                || (str_starts_with($segment, '.') && strtolower($segment) !== '.env.example')) {
                $this->refuse($path);
            }
        }

        $lower = strtolower($path);

        if (in_array(strtolower($segments[0]), self::DENIED_FIRST, true)
            || preg_match(self::DENIED_FILES, $segments[count($segments) - 1]) === 1) {
            $this->refuse($path);
        }

        foreach (self::DENIED_PREFIX as $prefix) {
            if ($lower === $prefix || str_starts_with($lower, "{$prefix}/")) {
                $this->refuse($path);
            }
        }

        // No part of it may be a link leading somewhere else.
        $root = str_replace('\\', '/', (string) realpath($this->base));
        $walked = '';

        foreach ($segments as $segment) {
            $walked .= "/{$segment}";
            $real = realpath($root . $walked);

            if ($real !== false && strcasecmp(str_replace('\\', '/', $real), $root . $walked) !== 0) {
                $this->refuse($path);
            }
        }

        return $path;
    }

    public function read(string $path): string
    {
        $plain = str_replace('\\', '/', $path);

        if (str_starts_with($plain, self::DOCS) && str_ends_with($plain, '.md') && !str_contains($plain, '..')) {
            return $this->contents($plain) ?? throw new \RuntimeException("There is no file {$plain}.");
        }

        $path = $this->path($path);

        return $this->redactor->secrets($this->current($path) ?? throw new \RuntimeException("There is no file {$path}."));
    }

    /**
     * @return list<string>
     */
    public function files(string $directory = ''): array
    {
        $directory = trim($directory, '/\\ ');
        $directory = $directory === '' || $directory === '.' ? '' : $this->path($directory);
        $found = [];
        $this->walk($directory, $found);

        foreach ($this->changes as $path => $change) {
            if ($directory === '' || str_starts_with($path, "{$directory}/")) {
                $found = array_values(array_diff($found, [$path]));

                if ($change['after'] !== null) {
                    $found[] = $path;
                }
            }
        }

        sort($found);

        return $found;
    }

    /**
     * @return list<string> "path:line: text", at most 60
     */
    public function search(string $text): array
    {
        $matches = [];

        foreach ($text === '' ? [] : $this->files() as $path) {
            try {
                $contents = $this->read($path);
            } catch (\RuntimeException) {
                continue;
            }

            foreach (explode("\n", $contents) as $number => $line) {
                if (stripos($line, $text) !== false) {
                    $matches[] = $path . ':' . ($number + 1) . ': ' . mb_strimwidth(trim($line), 0, 200, '…');

                    if (count($matches) === 60) {
                        return $matches;
                    }
                }
            }
        }

        return $matches;
    }

    public function write(string $path, string $contents): void
    {
        $path = $this->path($path);
        $old = (string) $this->current($path);

        // It only saw a placeholder there: writing it would destroy the value.
        if (substr_count($contents, Redactor::HIDDEN) > substr_count($old, Redactor::HIDDEN)) {
            throw new \RuntimeException('The text holds "' . Redactor::HIDDEN . '", which stands for a secret. Use edit_file around it, or env().');
        }

        if (strlen($contents) > self::MAX_BYTES) {
            throw new \RuntimeException('That file would be too large.');
        }

        $this->stage($path, $contents);
    }

    public function edit(string $path, string $old, string $new): void
    {
        $path = $this->path($path);
        $text = $this->current($path) ?? throw new \RuntimeException("There is no file {$path}.");

        // The assistant writes "\n"; keep the line endings of the file.
        $crlf = str_contains($text, "\r\n");
        $plain = str_replace("\r\n", "\n", $text);
        $old = str_replace("\r\n", "\n", $old);
        $count = $old === '' ? 0 : substr_count($plain, $old);

        if ($count !== 1) {
            throw new \RuntimeException($count === 0 ? 'The old text is not in the file.' : 'The old text occurs more than once; give more of it.');
        }

        $result = str_replace($old, str_replace("\r\n", "\n", $new), $plain);
        $this->write($path, $crlf ? str_replace("\n", "\r\n", $result) : $result);
    }

    public function delete(string $path): void
    {
        $path = $this->path($path);

        if ($this->current($path) === null) {
            throw new \RuntimeException("There is no file {$path}.");
        }

        $this->stage($path, null);
    }

    /**
     * @return array<string, array{before: ?string, after: ?string}> by path
     */
    public function changes(): array
    {
        ksort($this->changes);

        return $this->changes;
    }

    /**
     * @param list<string> $paths of the staged changes to carry out
     */
    public function apply(array $paths): void
    {
        foreach ($paths as $path) {
            // The developer may have edited it while the assistant was working.
            if ($this->contents($this->path($path)) !== $this->changes[$path]['before']) {
                throw new \RuntimeException("{$path} changed in the meantime.");
            }
        }

        foreach ($paths as $path) {
            $file = "{$this->base}/{$path}";
            $after = $this->changes[$path]['after'];

            if ($after === null) {
                $done = @unlink($file);
            } else {
                $directory = dirname($file);
                $done = (is_dir($directory) || @mkdir($directory, 0775, true)) && file_put_contents($file, $after, LOCK_EX) !== false;
            }

            if (!$done) {
                throw new \RuntimeException("Could not change {$path}.");
            }
        }
    }

    /**
     * The file as it would be with what has been proposed so far.
     */
    private function current(string $path): ?string
    {
        return array_key_exists($path, $this->changes) ? $this->changes[$path]['after'] : $this->contents($path);
    }

    private function stage(string $path, ?string $after): void
    {
        $before = array_key_exists($path, $this->changes) ? $this->changes[$path]['before'] : $this->contents($path);

        if ($before === $after) {
            unset($this->changes[$path]);

            return;
        }

        $this->changes[$path] = ['before' => $before, 'after' => $after];
    }

    private function contents(string $path): ?string
    {
        $file = "{$this->base}/{$path}";
        clearstatcache(true, $file);

        if (!is_file($file)) {
            return null;
        }

        if (filesize($file) > self::MAX_BYTES) {
            throw new \RuntimeException("{$path} is too large.");
        }

        $text = (string) file_get_contents($file);

        if (str_contains($text, "\0")) {
            throw new \RuntimeException("{$path} is not a text file.");
        }

        return $text;
    }

    /**
     * @param list<string> $found
     */
    private function walk(string $directory, array &$found): void
    {
        foreach (scandir(rtrim("{$this->base}/{$directory}", '/')) ?: [] as $name) {
            $path = $directory === '' ? $name : "{$directory}/{$name}";

            if ($name === '.' || $name === '..' || count($found) >= 600) {
                continue;
            }

            try {
                $this->path($path);
            } catch (\RuntimeException) {
                continue;
            }

            if (is_dir("{$this->base}/{$path}")) {
                $this->walk($path, $found);
            } else {
                $found[] = $path;
            }
        }
    }

    private function refuse(string $path): never
    {
        throw new \RuntimeException("The path [{$path}] is not open to the assistant.");
    }
}
