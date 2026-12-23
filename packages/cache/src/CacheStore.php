<?php

declare(strict_types=1);

namespace Exora\Cache;

/**
 * Cache store contract. Implementations: file (default) and array (tests).
 */
interface CacheStore
{
    /**
     * Get an item, or null when missing/expired.
     */
    public function get(string $key): mixed;

    /**
     * Store an item for $seconds (null = forever).
     */
    public function put(string $key, mixed $value, ?int $seconds = null): bool;

    public function forget(string $key): bool;

    public function flush(): bool;

    public function has(string $key): bool;

    /**
     * Increment a numeric value atomically; returns the new value.
     */
    public function increment(string $key, int $step = 1): int;

    /**
     * Add an item only if it does not exist (atomic). Returns true on success.
     */
    public function add(string $key, mixed $value, ?int $seconds = null): bool;
}
