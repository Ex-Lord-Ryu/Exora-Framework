<?php

declare(strict_types=1);

namespace Exora\Auth;

/**
 * One locked JSON file per key, so attempts survive between requests and
 * parallel requests cannot overwrite each other's count.
 */
class FileRateLimitStore implements AtomicRateLimitStore
{
    public function __construct(protected string $directory)
    {
    }

    public function get(string $key): mixed
    {
        $content = is_file($this->path($key)) ? @file_get_contents($this->path($key)) : false;

        return $content === false ? null : json_decode($content, true);
    }

    public function put(string $key, mixed $value): void
    {
        $this->update($key, static fn (): mixed => $value);
    }

    public function forget(string $key): void
    {
        if (is_file($this->path($key))) {
            @unlink($this->path($key));
        }
    }

    public function update(string $key, \Closure $callback): mixed
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new \RuntimeException("Unable to create rate limit directory [{$this->directory}].");
        }

        $handle = fopen($this->path($key), 'c+');

        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new \RuntimeException('Unable to lock the rate limit file.');
        }

        try {
            $value = $callback(json_decode((string) stream_get_contents($handle), true));

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($value, JSON_THROW_ON_ERROR));
            fflush($handle);

            return $value;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    protected function path(string $key): string
    {
        return rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    }
}
