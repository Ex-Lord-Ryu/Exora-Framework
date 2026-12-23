<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Http\Exception\RateLimitExceededException;

/**
 * Simple fixed-window rate limiter. Without a store the counts live only for the
 * current request; AuthServiceProvider passes a file store.
 * Used for login attempts and AI endpoints.
 */
class RateLimiter
{
    /** @var array<string, array{attempts: int, reset_at: int}> */
    protected array $buckets = [];

    public function __construct(protected ?SessionRateLimitStore $store = null)
    {
    }

    public function tooManyAttempts(string $key, int $maxAttempts): bool
    {
        $bucket = $this->bucket($key);

        if ($bucket === null) {
            return false;
        }

        if ($bucket['reset_at'] <= time()) {
            $this->clear($key);

            return false;
        }

        return $bucket['attempts'] >= $maxAttempts;
    }

    public function hit(string $key, int $decaySeconds = 60): int
    {
        $increment = static function (mixed $bucket) use ($decaySeconds): array {
            $now = time();

            if (!is_array($bucket) || !isset($bucket['attempts'], $bucket['reset_at']) || $bucket['reset_at'] <= $now) {
                $bucket = ['attempts' => 0, 'reset_at' => $now + $decaySeconds];
            }

            return ['attempts' => (int) $bucket['attempts'] + 1, 'reset_at' => (int) $bucket['reset_at']];
        };

        if ($this->store instanceof AtomicRateLimitStore) {
            $bucket = $this->store->update('rate:' . $key, $increment);

            return (int) $bucket['attempts'];
        }

        $bucket = $increment($this->bucket($key));
        $this->save($key, $bucket);

        return $bucket['attempts'];
    }

    public function attempts(string $key): int
    {
        $bucket = $this->bucket($key);

        return $bucket !== null && $bucket['reset_at'] > time() ? $bucket['attempts'] : 0;
    }

    public function availableIn(string $key): int
    {
        $bucket = $this->bucket($key);

        return $bucket !== null ? max(0, $bucket['reset_at'] - time()) : 0;
    }

    public function clear(string $key): void
    {
        if ($this->store !== null) {
            $this->store->forget('rate:' . $key);
        } else {
            unset($this->buckets[$key]);
        }
    }

    public function hitAndCheck(string $key, int $maxAttempts, int $decaySeconds = 60): void
    {
        if ($this->hit($key, $decaySeconds) > $maxAttempts) {
            $seconds = $this->availableIn($key);
            throw new RateLimitExceededException('Too many attempts. Please try again later.', $seconds);
        }
    }

    /**
     * @return array{attempts: int, reset_at: int}|null
     */
    protected function bucket(string $key): ?array
    {
        if ($this->store !== null) {
            $data = $this->store->get('rate:' . $key);

            if (is_array($data) && isset($data['attempts'], $data['reset_at'])) {
                return ['attempts' => (int) $data['attempts'], 'reset_at' => (int) $data['reset_at']];
            }

            return null;
        }

        return $this->buckets[$key] ?? null;
    }

    /**
     * @param array{attempts: int, reset_at: int} $bucket
     */
    protected function save(string $key, array $bucket): void
    {
        if ($this->store !== null) {
            $this->store->put('rate:' . $key, $bucket);

            return;
        }

        $this->buckets[$key] = $bucket;
    }
}
