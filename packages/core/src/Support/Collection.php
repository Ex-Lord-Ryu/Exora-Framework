<?php

declare(strict_types=1);

namespace Exora\Core\Support;

use ArrayAccess;
use ArrayIterator;
use Countable;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * Minimal collection helper for collect().
 *
 * @implements ArrayAccess<array-key, mixed>
 * @implements IteratorAggregate<array-key, mixed>
 * @phpstan-consistent-constructor
 */
class Collection implements ArrayAccess, Countable, IteratorAggregate, JsonSerializable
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

    /**
     * One value of every item, optionally keyed by another: pluck('name', 'id').
     * Items are arrays or objects; "a.b" reads deeper.
     *
     * @return array<int|string, mixed>
     */
    public function pluck(string $value, ?string $key = null): array
    {
        $result = [];

        foreach ($this->items as $item) {
            if ($key === null) {
                $result[] = data_get($item, $value);
            } else {
                $result[(string) data_get($item, $key)] = data_get($item, $value);
            }
        }

        return $result;
    }

    /**
     * Items whose $key compares as said: where('price', '>', 100).
     */
    public function where(string $key, mixed $operator, mixed $value = null): static
    {
        if (func_num_args() === 2) {
            [$operator, $value] = ['=', $operator];
        }

        return $this->only(static function (mixed $item) use ($key, $operator, $value): bool {
            $actual = data_get($item, $key);

            return match ($operator) {
                '=', '==' => $actual == $value,
                '===' => $actual === $value,
                '!=', '<>' => $actual != $value,
                '>' => $actual > $value,
                '>=' => $actual >= $value,
                '<' => $actual < $value,
                '<=' => $actual <= $value,
                default => throw new \InvalidArgumentException('Unknown operator [' . (is_string($operator) ? $operator : get_debug_type($operator)) . '].'),
            };
        });
    }

    /**
     * @param string|(callable(mixed): mixed) $by a key, or a function
     */
    public function sortBy(string|callable $by, bool $descending = false): static
    {
        $read = $this->reader($by);
        $items = $this->items;
        uasort($items, static fn (mixed $a, mixed $b): int => $descending ? $read($b) <=> $read($a) : $read($a) <=> $read($b));

        return new static($items);
    }

    /**
     * @param string|(callable(mixed): mixed) $by
     */
    public function sortByDesc(string|callable $by): static
    {
        return $this->sortBy($by, true);
    }

    /**
     * @param string|(callable(mixed): mixed) $by
     *
     * @return Collection of collections, keyed by the value
     */
    public function groupBy(string|callable $by): Collection
    {
        $read = $this->reader($by);
        $groups = [];

        foreach ($this->items as $item) {
            $groups[$this->asKey($read($item))][] = $item;
        }

        return new Collection(array_map(static fn (array $group): static => new static($group), $groups));
    }

    /**
     * @param string|(callable(mixed): mixed) $by
     */
    public function keyBy(string|callable $by): Collection
    {
        $read = $this->reader($by);
        $keyed = [];

        foreach ($this->items as $item) {
            $keyed[$this->asKey($read($item))] = $item;
        }

        return new Collection($keyed);
    }

    /**
     * @param string|(callable(mixed): mixed)|null $by
     */
    public function sum(string|callable|null $by = null): int|float
    {
        return array_sum($this->numbers($by));
    }

    /**
     * @param string|(callable(mixed): mixed)|null $by
     */
    public function avg(string|callable|null $by = null): int|float|null
    {
        $numbers = $this->numbers($by);

        return $numbers === [] ? null : array_sum($numbers) / count($numbers);
    }

    /**
     * @param string|(callable(mixed): mixed)|null $by
     */
    public function min(string|callable|null $by = null): int|float|null
    {
        $numbers = $this->numbers($by);

        return $numbers === [] ? null : min($numbers);
    }

    /**
     * @param string|(callable(mixed): mixed)|null $by
     */
    public function max(string|callable|null $by = null): int|float|null
    {
        $numbers = $this->numbers($by);

        return $numbers === [] ? null : max($numbers);
    }

    /**
     * @param string|(callable(mixed): mixed)|null $by
     */
    public function unique(string|callable|null $by = null): static
    {
        $read = $by === null ? static fn (mixed $item): mixed => $item : $this->reader($by);
        $seen = [];

        return $this->only(static function (mixed $item) use ($read, &$seen): bool {
            $key = serialize($read($item));

            if (isset($seen[$key])) {
                return false;
            }

            return $seen[$key] = true;
        });
    }

    public function contains(mixed $value): bool
    {
        return in_array($value, $this->items, true);
    }

    public function reverse(): static
    {
        return new static(array_reverse($this->items, true));
    }

    /**
     * The first $count items; the last ones when negative.
     */
    public function take(int $count): static
    {
        return new static($count < 0 ? array_slice($this->items, $count, null, true) : array_slice($this->items, 0, $count, true));
    }

    public function skip(int $count): static
    {
        return new static(array_slice($this->items, $count, null, true));
    }

    /**
     * @return Collection of collections of $size items
     */
    public function chunk(int $size): Collection
    {
        return new Collection($size < 1 ? [] : array_map(static fn (array $chunk): static => new static($chunk), array_chunk($this->items, $size)));
    }

    public function last(mixed $default = null): mixed
    {
        $key = array_key_last($this->items);

        return $key === null ? ($default instanceof \Closure ? $default() : $default) : $this->items[$key];
    }

    /**
     * @param callable(mixed, mixed): mixed $callback
     */
    public function reduce(callable $callback, mixed $initial = null): mixed
    {
        return array_reduce($this->items, $callback, $initial);
    }

    public function implode(string $glue, ?string $key = null): string
    {
        return implode($glue, $key === null ? $this->items : $this->pluck($key));
    }

    public function isNotEmpty(): bool
    {
        return !$this->isEmpty();
    }

    /**
     * @return array<int|string, mixed>
     */
    public function toArray(): array
    {
        return array_map(static fn (mixed $item): mixed => is_object($item) && method_exists($item, 'toArray') ? $item->toArray() : $item, $this->items);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param callable(mixed): bool $keep
     */
    private function only(callable $keep): static
    {
        return new static(array_filter($this->items, $keep));
    }

    /**
     * @param string|(callable(mixed): mixed) $by
     *
     * @return callable(mixed): mixed
     */
    private function reader(string|callable $by): callable
    {
        return is_string($by) ? static fn (mixed $item): mixed => data_get($item, $by) : $by;
    }

    /**
     * @param string|(callable(mixed): mixed)|null $by
     *
     * @return list<int|float>
     */
    private function numbers(string|callable|null $by): array
    {
        $read = $by === null ? static fn (mixed $item): mixed => $item : $this->reader($by);
        $numbers = [];

        foreach ($this->items as $item) {
            $value = $read($item);

            if (is_numeric($value)) {
                $numbers[] = $value + 0;
            }
        }

        return $numbers;
    }

    private function asKey(mixed $value): int|string
    {
        return match (true) {
            is_int($value) => $value,
            $value instanceof \BackedEnum => $value->value,
            $value === null, is_scalar($value), $value instanceof \Stringable => (string) $value,
            default => throw new \InvalidArgumentException('Cannot group by a value of type ' . get_debug_type($value) . '.'),
        };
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
