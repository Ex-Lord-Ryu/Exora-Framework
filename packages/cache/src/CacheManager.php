<?php

declare(strict_types=1);

namespace Exora\Cache;

use Closure;
use DateInterval;
use DateTimeInterface;

/**
 * Cache repository with TTL helpers, remember(), and rememberForever().
 */
class CacheManager
{
    public function __construct(protected CacheStore $store)
    {
    }

    public function store(): CacheStore
    {
        return $this->store;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->store->get($key);

        if ($value === null) {
            return $default instanceof Closure ? $default() : $default;
        }

        return $value;
    }

    public function put(string $key, mixed $value, int|DateInterval|DateTimeInterface|null $ttl = null): bool
    {
        return $this->store->put($key, $value, $this->seconds($ttl));
    }

    public function set(string $key, mixed $value, int|DateInterval|DateTimeInterface|null $ttl = null): bool
    {
        return $this->put($key, $value, $ttl);
    }

    public function forever(string $key, mixed $value): bool
    {
        return $this->store->put($key, $value, null);
    }

    public function has(string $key): bool
    {
        return $this->store->has($key);
    }

    public function missing(string $key): bool
    {
        return !$this->has($key);
    }

    public function forget(string $key): bool
    {
        return $this->store->forget($key);
    }

    public function flush(): bool
    {
        return $this->store->flush();
    }

    /**
     * Get from cache or compute and store the value.
     */
    public function remember(string $key, int|DateInterval|DateTimeInterface|null $ttl, Closure $callback): mixed
    {
        $value = $this->store->get($key);

        if ($value !== null) {
            return $value;
        }

        $value = $callback();

        $this->put($key, $value, $ttl);

        return $value;
    }

    public function rememberForever(string $key, Closure $callback): mixed
    {
        return $this->remember($key, null, $callback);
    }

    public function increment(string $key, int $step = 1): int
    {
        return $this->store->increment($key, $step);
    }

    public function decrement(string $key, int $step = 1): int
    {
        return $this->store->increment($key, -$step);
    }

    public function add(string $key, mixed $value, int|DateInterval|DateTimeInterface|null $ttl = null): bool
    {
        return $this->store->add($key, $value, $this->seconds($ttl));
    }

    /**
     * Get-or-set using a lock to avoid stampedes. Only works with stores
     * that implement add() atomically.
     */
    public function flexible(string $key, int $ttl, Closure $callback, int $lockSeconds = 10): mixed
    {
        $value = $this->store->get($key);

        if ($value !== null) {
            return $value;
        }

        $lockKey = 'lock:' . $key;

        if ($this->store->add($lockKey, 1, $lockSeconds)) {
            try {
                $value = $callback();
                $this->put($key, $value, $ttl);

                return $value;
            } finally {
                $this->store->forget($lockKey);
            }
        }

        // Another process is computing; wait briefly then re-read.
        usleep(50_000);
        $value = $this->store->get($key);

        return $value !== null ? $value : $callback();
    }

    public function seconds(int|DateInterval|DateTimeInterface|null $ttl): ?int
    {
        if ($ttl === null) {
            return null;
        }

        if ($ttl instanceof DateTimeInterface) {
            return max(0, $ttl->getTimestamp() - time());
        }

        if ($ttl instanceof DateInterval) {
            $now = new \DateTimeImmutable();

            return max(0, $now->add($ttl)->getTimestamp() - $now->getTimestamp());
        }

        return max(0, $ttl);
    }
}
