<?php

declare(strict_types=1);

namespace Exora\Core\Config;

use Exora\Core\Support\Arr;

class Repository
{
    /** @var array<string, mixed> */
    protected array $items = [];

    /**
     * @param array<string, mixed> $items
     */
    public function __construct(array $items = [])
    {
        $this->items = $items;
    }

    public function get(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->items;
        }

        if (Arr::has($this->items, $key)) {
            return Arr::get($this->items, $key);
        }

        return $default instanceof \Closure ? $default() : $default;
    }

    public function set(string $key, mixed $value = null): void
    {
        Arr::set($this->items, $key, $value);
    }

    public function has(string $key): bool
    {
        return Arr::has($this->items, $key);
    }

    public function forget(string $key): void
    {
        Arr::forget($this->items, $key);
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->items;
    }

    /**
     * @param array<string, mixed> $items
     */
    public function merge(array $items): void
    {
        $this->items = array_replace_recursive($this->items, $items);
    }
}
