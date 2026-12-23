<?php

declare(strict_types=1);

namespace Exora\Auth;

/**
 * A store that can change a value without another request interleaving.
 */
interface AtomicRateLimitStore extends SessionRateLimitStore
{
    /**
     * @param \Closure(mixed): mixed $callback receives the current value, returns the new one
     */
    public function update(string $key, \Closure $callback): mixed;
}
