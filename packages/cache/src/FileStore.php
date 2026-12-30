<?php

declare(strict_types=1);

namespace Exora\Cache;

use Exora\Core\Support\AtomicFile;

/**
 * File-based cache store: one serialized file per key with atomic writes and
 * an expiry timestamp.
 */
class FileStore implements CacheStore
{
    /**
     * @param int $pruneChance one write in this many also removes expired
     *                         files; 0 never does
     */
    public function __construct(protected string $directory, protected int $pruneChance = 1000)
    {
    }

    public function get(string $key): mixed
    {
        $entry = $this->read($key);

        if ($entry === null) {
            return null;
        }

        if ($this->expired($entry)) {
            // Checked again under the lock: another process may have just
            // written a new value.
            $this->locked(function () use ($key): void {
                $current = $this->read($key);

                if ($current !== null && $this->expired($current)) {
                    @unlink($this->path($key));
                }
            });

            return null;
        }

        return $entry['value'];
    }

    /**
     * @return array{value: mixed, expires_at: int|null}|null
     */
    private function read(string $key): ?array
    {
        $file = $this->path($key);
        $content = AtomicFile::read($file);

        if ($content === null) {
            return null;
        }

        $data = @unserialize($content, ['allowed_classes' => true]);

        if (!is_array($data) || !array_key_exists('value', $data)) {
            return null;
        }

        $expiresAt = $data['expires_at'] ?? null;

        return ['value' => $data['value'], 'expires_at' => $expiresAt === null ? null : (int) $expiresAt];
    }

    /**
     * @param array{value: mixed, expires_at: int|null} $entry
     */
    private function expired(array $entry): bool
    {
        return $entry['expires_at'] !== null && time() >= $entry['expires_at'];
    }

    /**
     * One process at a time, for what reads and then writes.
     *
     * @template T
     *
     * @param \Closure(): T $operation
     *
     * @return T
     */
    private function locked(\Closure $operation): mixed
    {
        $this->ensureDirectory();
        $handle = fopen(rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . '.lock', 'c');

        if ($handle === false) {
            throw new CacheException("Unable to lock the cache directory [{$this->directory}].");
        }

        try {
            flock($handle, LOCK_EX);

            return $operation();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function put(string $key, mixed $value, ?int $seconds = null): bool
    {
        $this->ensureDirectory();

        $payload = serialize([
            'value' => $value,
            'expires_at' => $seconds !== null ? time() + max(0, $seconds) : null,
        ]);

        $written = AtomicFile::write($this->path($key), $payload);

        if ($this->pruneChance > 0 && random_int(1, $this->pruneChance) === 1) {
            $this->prune();
        }

        return $written;
    }

    /**
     * Remove the files of entries that have expired. Returns how many.
     */
    public function prune(): int
    {
        $removed = 0;

        foreach (glob(rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . '*.cache') ?: [] as $file) {
            // No objects are built: only the expiry matters here.
            $data = @unserialize((string) AtomicFile::read($file), ['allowed_classes' => false]);
            $expiresAt = is_array($data) ? ($data['expires_at'] ?? null) : null;

            if (is_int($expiresAt) && time() >= $expiresAt && @unlink($file)) {
                $removed++;
            }
        }

        return $removed;
    }

    public function forget(string $key): bool
    {
        $file = $this->path($key);

        if (is_file($file)) {
            return @unlink($file);
        }

        return true;
    }

    public function flush(): bool
    {
        foreach (glob(rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . '*.cache') ?: [] as $file) {
            @unlink($file);
        }

        return true;
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    public function increment(string $key, int $step = 1): int
    {
        return $this->locked(function () use ($key, $step): int {
            $entry = $this->read($key);

            if ($entry !== null && $this->expired($entry)) {
                $entry = null;
            }

            $current = $entry['value'] ?? null;
            $value = (is_numeric($current) ? (int) $current : 0) + $step;
            // The counter keeps the lifetime it was given.
            $expiresAt = $entry['expires_at'] ?? null;
            $this->put($key, $value, $expiresAt === null ? null : $expiresAt - time());

            return $value;
        });
    }

    public function add(string $key, mixed $value, ?int $seconds = null): bool
    {
        return $this->locked(function () use ($key, $value, $seconds): bool {
            $entry = $this->read($key);

            if ($entry !== null && !$this->expired($entry)) {
                return false;
            }

            return $this->put($key, $value, $seconds);
        });
    }

    public function directory(): string
    {
        return $this->directory;
    }

    protected function path(string $key): string
    {
        return rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . sha1($key) . '.cache';
    }

    protected function ensureDirectory(): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new CacheException("Unable to create cache directory [{$this->directory}].");
        }
    }
}
