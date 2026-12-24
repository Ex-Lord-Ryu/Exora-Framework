<?php

declare(strict_types=1);

namespace Exora\Console\Support;

/**
 * Copies of the project's own files, taken before an assistant changes them, so
 * that they can be put back. It works without git and never touches .env, the
 * database, installed packages, or storage.
 */
class Checkpoints
{
    public const KEEP = 30;

    private const DIRECTORY = 'storage/vibe';

    // Uploads and archives are not what an assistant edits.
    private const MAX_BYTES = 5 * 1024 * 1024;

    private const SKIP_PATHS = ['storage', 'bootstrap/cache', 'public/storage'];

    private const SKIP_NAMES = ['.git', 'vendor', 'node_modules'];

    private const SKIP_FILES = '/^(\.env(?!\.example$)(\..*)?|auth\.json|.*\.(sqlite\d?(-\w+)?|pem|key))$/i';

    public function __construct(private readonly string $base, private readonly int $maxBytes = self::MAX_BYTES)
    {
    }

    /**
     * @return array{id: string, at: float, label: string, safety: bool, files: array<string, string>, dirs: list<string>, skipped: list<string>}
     */
    public function create(string $label = '', bool $safety = false): array
    {
        $now = $this->scan();
        $this->directory($this->store('objects'));
        $this->directory($this->store('checkpoints'));

        // Copies of the source do not belong in the repository.
        if (!is_file($this->store('.gitignore'))) {
            $this->put($this->store('.gitignore'), "*\n");
        }

        foreach ($now['files'] as $path => $hash) {
            $object = $this->store("objects/{$hash}");

            if (!is_file($object) && !@copy($this->path($path), $object)) {
                throw new \RuntimeException("Could not copy {$path}.");
            }
        }

        $at = microtime(true);
        $checkpoint = [
            'id' => date('Ymd-His', (int) $at) . '-' . bin2hex(random_bytes(2)),
            'at' => $at,
            'label' => $label,
            'safety' => $safety,
        ] + $now;

        $this->put($this->store("checkpoints/{$checkpoint['id']}.json"), json_encode($checkpoint, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        $this->prune();

        return $checkpoint;
    }

    /**
     * @return list<array{id: string, at: float, label: string, safety: bool, files: array<string, string>, dirs: list<string>, skipped: list<string>}> newest first
     */
    public function all(): array
    {
        $all = [];

        foreach (glob($this->store('checkpoints') . '/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);

            if (is_array($data) && isset($data['id'], $data['at'], $data['files'])) {
                /** @var array{id: string, at: float, label: string, safety: bool, files: array<string, string>, dirs: list<string>, skipped: list<string>} $data */
                $all[] = $data;
            }
        }

        usort($all, static fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return $all;
    }

    /**
     * What going back to a checkpoint would do.
     *
     * @return array{changed: list<string>, missing: list<string>, added: list<string>}
     */
    public function diff(string $id): array
    {
        $then = $this->find($id);
        $now = $this->scan();
        // A file left out on either side is unknown: neither restore nor delete it.
        $unknown = array_flip([...$then['skipped'], ...$now['skipped']]);
        $before = array_diff_key($then['files'], $unknown);
        $after = array_diff_key($now['files'], $unknown);
        $changed = [];

        foreach (array_intersect_key($before, $after) as $path => $hash) {
            if ($after[$path] !== $hash) {
                $changed[] = (string) $path;
            }
        }

        return [
            'changed' => $changed,
            'missing' => array_map('strval', array_keys(array_diff_key($before, $after))),
            'added' => array_map('strval', array_keys(array_diff_key($after, $before))),
        ];
    }

    /**
     * Put the files back as they were. What is there now is saved first.
     *
     * @return string the id that brings the present state back
     */
    public function restore(string $id): string
    {
        $then = $this->find($id);
        $diff = $this->diff($id);

        // Everything needed must be there before anything is touched.
        foreach ([...$diff['changed'], ...$diff['missing']] as $path) {
            if (!is_file($this->store("objects/{$then['files'][$path]}"))) {
                throw new \RuntimeException("The copy of {$path} is gone; nothing was changed.");
            }
        }

        $safety = $this->create("before going back to {$id}", true);

        foreach ($diff['added'] as $path) {
            if (!@unlink($this->path($path))) {
                throw new \RuntimeException("Could not delete {$path}. To return: php exora vibe:undo {$safety['id']}");
            }

            // Folders that came with the new files.
            for ($dir = dirname($path); $dir !== '.' && !in_array($dir, $then['dirs'], true); $dir = dirname($dir)) {
                if (!@rmdir($this->path($dir))) {
                    break;
                }
            }
        }

        foreach ([...$diff['changed'], ...$diff['missing']] as $path) {
            $this->directory(dirname($this->path($path)));

            if (!@copy($this->store("objects/{$then['files'][$path]}"), $this->path($path))) {
                throw new \RuntimeException("Could not write {$path}. To return: php exora vibe:undo {$safety['id']}");
            }
        }

        return $safety['id'];
    }

    /**
     * @return array{id: string, at: float, label: string, safety: bool, files: array<string, string>, dirs: list<string>, skipped: list<string>}
     */
    public function find(string $id): array
    {
        foreach ($this->all() as $checkpoint) {
            if ($checkpoint['id'] === $id) {
                return $checkpoint;
            }
        }

        throw new \RuntimeException("There is no checkpoint [{$id}].");
    }

    /**
     * @return array{files: array<string, string>, dirs: list<string>, skipped: list<string>}
     */
    private function scan(): array
    {
        $found = ['files' => [], 'dirs' => [], 'skipped' => []];
        $root = realpath($this->base);

        if ($root === false) {
            throw new \RuntimeException('The project folder is gone.');
        }

        $this->walk($root, '', $found);

        return $found;
    }

    /**
     * @param array{files: array<string, string>, dirs: list<string>, skipped: list<string>} $found
     */
    private function walk(string $root, string $relative, array &$found): void
    {
        $directory = $relative === '' ? $root : "{$root}/{$relative}";

        foreach (scandir($directory) ?: [] as $name) {
            if ($name === '.' || $name === '..' || in_array($name, self::SKIP_NAMES, true)) {
                continue;
            }

            $path = $relative === '' ? $name : "{$relative}/{$name}";
            $full = "{$root}/{$path}";

            // Links and Windows junctions lead elsewhere: never follow them.
            if (in_array($path, self::SKIP_PATHS, true) || is_link($full) || !$this->inPlace($full)) {
                continue;
            }

            if (is_dir($full)) {
                $found['dirs'][] = $path;
                $this->walk($root, $path, $found);
            } elseif (preg_match(self::SKIP_FILES, $name) !== 1) {
                clearstatcache(true, $full);

                if (filesize($full) > $this->maxBytes) {
                    $found['skipped'][] = $path;

                    continue;
                }

                $hash = @hash_file('sha256', $full);

                if ($hash === false) {
                    throw new \RuntimeException("Could not read {$path}.");
                }

                $found['files'][$path] = $hash;
            }
        }
    }

    private function inPlace(string $full): bool
    {
        $real = realpath($full);

        return $real !== false && strcasecmp(str_replace('\\', '/', $real), str_replace('\\', '/', $full)) === 0;
    }

    private function prune(): void
    {
        $all = $this->all();

        if (count($all) <= self::KEEP) {
            return;
        }

        foreach (array_slice($all, self::KEEP) as $old) {
            @unlink($this->store("checkpoints/{$old['id']}.json"));
        }

        $used = [];

        foreach (array_slice($all, 0, self::KEEP) as $checkpoint) {
            $used += array_flip($checkpoint['files']);
        }

        foreach (glob($this->store('objects') . '/*') ?: [] as $object) {
            if (!isset($used[basename($object)])) {
                @unlink($object);
            }
        }
    }

    private function path(string $relative): string
    {
        if (in_array('..', explode('/', $relative), true)) {
            throw new \RuntimeException("Unsafe path [{$relative}].");
        }

        return rtrim($this->base, '/\\') . '/' . $relative;
    }

    private function store(string $relative): string
    {
        return $this->path(self::DIRECTORY . '/' . $relative);
    }

    private function directory(string $path): void
    {
        if (!is_dir($path) && !@mkdir($path, 0775, true) && !is_dir($path)) {
            throw new \RuntimeException("Could not create {$path}.");
        }
    }

    private function put(string $file, string $contents): void
    {
        if (file_put_contents($file, $contents, LOCK_EX) === false) {
            throw new \RuntimeException("Could not write {$file}.");
        }
    }
}
