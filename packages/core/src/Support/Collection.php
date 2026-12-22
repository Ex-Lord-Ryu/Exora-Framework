<?php

declare(strict_types=1);

namespace Exora\Core\Support;

use ArrayAccess;
use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * Minimal collection helper for collect().
 *
 * @implements ArrayAccess<array-key, mixed>
 * @implements IteratorAggregate<array-key, mixed>
 */
class Collection implements ArrayAccess, Countable, IteratorAggregate
{
    /** @var array<array-key, mixed> */
    protected array $items;

    /**
     * @param array<array-key, mixed> $items
     */
    public function __construct(array $items = [])
    {
        $this->items = $items;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function all(): array
    {
        return $this->items;
    }

    /**
     * @param callable(mixed, array-key): mixed $callback
     */
    public function map(callable $callback): Collection
    {
        $result = [];

        foreach ($this->items as $key => $value) {
            $result[$key] = $callback($value, $key);
        }

        return new Collection($result);
    }

    /**
     * @param callable(mixed, array-key): bool $callback
     */
    public function filter(?callable $callback = null): Collection
    {
        $filtered = $callback === null ? array_filter($this->items) : array_filter($this->items, $callback, ARRAY_FILTER_USE_BOTH);

        return new Collection($filtered);
    }

    public function first(mixed $default = null): mixed
    {
        foreach ($this->items as $value) {
            return $value;
        }

        return $default instanceof \Closure ? $default() : $default;
    }

    /**
     * @param callable(mixed, array-key): mixed $callback
     * @return $this
     */
    public function each(callable $callback): static
    {
        foreach ($this->items as $key => $value) {
            if ($callback($value, $key) === false) {
                break;
            }
        }

        return $this;
    }

    /**
     * @return list<mixed>
     */
    public function values(): array
    {
        return array_values($this->items);
    }

    /**
     * @return list<array-key>
     */
    public function keys(): array
    {
        return array_keys($this->items);
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->items[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->items[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        if ($offset === null) {
            $this->items[] = $value;
        } else {
            $this->items[$offset] = $value;
        }
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->items[$offset]);
    }
}
