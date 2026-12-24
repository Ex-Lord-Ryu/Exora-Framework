<?php

declare(strict_types=1);

namespace Exora\Cache;

use Exora\Redis\Client;
use Exora\Redis\RedisException;

/**
 * Cache in Redis, shared by every server that uses the same one.
 */
class RedisStore implements CacheStore
{
    private readonly string $prefix;

    public function __construct(private readonly Client $redis)
    {
        $this->prefix = $redis->prefix() . 'cache:';
    }

    public function get(string $key): mixed
    {
        $stored = $this->redis->command('GET', $this->prefix . $key);

        return is_string($stored) ? $this->decode($stored) : null;
    }

    public function put(string $key, mixed $value, ?int $seconds = null): bool
    {
        // Redis refuses a lifetime of nothing: such an item is already gone.
        if ($seconds !== null && $seconds <= 0) {
            return $this->forget($key);
        }

        $this->redis->command('SET', $this->prefix . $key, $this->encode($value), ...($seconds === null ? [] : ['EX', $seconds]));

        return true;
    }

    public function forget(string $key): bool
    {
        $this->redis->command('DEL', $this->prefix . $key);

        return true;
    }

    /**
     * Only this application's cache: sessions and queued jobs stay.
     */
    public function flush(): bool
    {
        $pattern = addcslashes($this->prefix, '*?[]\\') . '*';
        $cursor = '0';

        do {
            [$cursor, $keys] = (array) $this->redis->command('SCAN', $cursor, 'MATCH', $pattern, 'COUNT', 500);

            if ($keys !== []) {
                $this->redis->command('DEL', ...(array) $keys);
            }
        } while ((string) $cursor !== '0');

        return true;
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    public function increment(string $key, int $step = 1): int
    {
        try {
            return (int) $this->redis->command('INCRBY', $this->prefix . $key, $step);
        } catch (RedisException $e) {
            $current = $this->get($key);

            if (!str_contains($e->getMessage(), 'not an integer')) {
                throw $e;
            }

            $value = (is_numeric($current) ? (int) $current : 0) + $step;
            $this->put($key, $value);

            return $value;
        }
    }

    public function add(string $key, mixed $value, ?int $seconds = null): bool
    {
        $lifetime = $seconds === null ? [] : ['EX', max(1, $seconds)];

        return $this->redis->command('SET', $this->prefix . $key, $this->encode($value), 'NX', ...$lifetime) === 'OK';
    }

    /**
     * Whole numbers stay plain, so Redis can add to them.
     */
    private function encode(mixed $value): string
    {
        return is_int($value) ? (string) $value : serialize($value);
    }

    private function decode(string $stored): mixed
    {
        if (preg_match('/^-?\d+$/', $stored) === 1) {
            return (int) $stored;
        }

        $value = @unserialize($stored, ['allowed_classes' => true]);

        return $value === false && $stored !== serialize(false) ? null : $value;
    }
}
