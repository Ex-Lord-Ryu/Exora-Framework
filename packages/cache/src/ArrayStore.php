<?php

declare(strict_types=1);

namespace Exora\Cache;

/**
 * In-memory cache store (tests and per-request caching).
 */
class ArrayStore implements CacheStore
{
    /** @var array<string, array{value: mixed, expires_at: ?int}> */
    protected array $items = [];

    public function get(string $key): mixed
    {
        if (!isset($this->items[$key])) {
            return null;
        }

        $entry = $this->items[$key];

        if ($entry['expires_at'] !== null && time() >= $entry['expires_at']) {
            unset($this->items[$key]);

            return null;
        }

        return $entry['value'];
    }

    public function put(string $key, mixed $value, ?int $seconds = null): bool
    {
        $this->items[$key] = [
            'value' => $value,
            'expires_at' => $seconds !== null ? time() + max(0, $seconds) : null,
        ];

        return true;
    }

    public function forget(string $key): bool
    {
        unset($this->items[$key]);

        return true;
    }

    public function flush(): bool
    {
        $this->items = [];

        return true;
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    public function increment(string $key, int $step = 1): int
    {
        $current = $this->get($key);
        $value = (is_numeric($current) ? (int) $current : 0) + $step;
        $expiresAt = $this->items[$key]['expires_at'] ?? null;
        $this->items[$key] = ['value' => $value, 'expires_at' => $expiresAt];

        return $value;
    }

    public function add(string $key, mixed $value, ?int $seconds = null): bool
    {
        if ($this->get($key) !== null) {
            return false;
        }

        return $this->put($key, $value, $seconds);
    }
}
