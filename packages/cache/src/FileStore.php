<?php

declare(strict_types=1);

namespace Exora\Cache;

/**
 * File-based cache store: one serialized file per key with atomic writes and
 * an expiry timestamp.
 */
class FileStore implements CacheStore
{
    public function __construct(protected string $directory)
    {
    }

    public function get(string $key): mixed
    {
        $file = $this->path($key);

        if (!is_file($file)) {
            return null;
        }

        $content = @file_get_contents($file);

        if ($content === false) {
            return null;
        }

        $data = @unserialize($content, ['allowed_classes' => true]);

        if (!is_array($data) || !array_key_exists('value', $data)) {
            return null;
        }

        $expiresAt = $data['expires_at'] ?? null;

        if ($expiresAt !== null && time() >= (int) $expiresAt) {
            @unlink($file);

            return null;
        }

        return $data['value'];
    }

    public function put(string $key, mixed $value, ?int $seconds = null): bool
    {
        $this->ensureDirectory();

        $payload = serialize([
            'value' => $value,
            'expires_at' => $seconds !== null ? time() + max(0, $seconds) : null,
        ]);

        $file = $this->path($key);
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (@file_put_contents($tmp, $payload, LOCK_EX) === false) {
            return false;
        }

        return @rename($tmp, $file);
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
        $current = $this->get($key);
        $value = (is_int($current) ? $current : (is_numeric($current) ? (int) $current : 0)) + $step;
        $this->put($key, $value);

        return $value;
    }

    public function add(string $key, mixed $value, ?int $seconds = null): bool
    {
        $this->ensureDirectory();
        $file = $this->path($key);
        $handle = @fopen($file, 'x');

        if ($handle === false) {
            // File exists; check if expired and try to replace it.
            $existing = $this->get($key);

            if ($existing !== null) {
                return false;
            }

            @unlink($file);
            $handle = @fopen($file, 'x');

            if ($handle === false) {
                return false;
            }
        }

        $payload = serialize([
            'value' => $value,
            'expires_at' => $seconds !== null ? time() + max(0, $seconds) : null,
        ]);

        fwrite($handle, $payload);
        fclose($handle);

        return true;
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
