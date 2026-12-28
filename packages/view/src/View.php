<?php

declare(strict_types=1);

namespace Exora\View;

use ArrayAccess;
use ArrayIterator;
use Countable;
use IteratorAggregate;
use JsonSerializable;
use Stringable;
use Traversable;

/**
 * A single template instance. Rendering compiles the template (with caching)
 * and evaluates it in an isolated scope containing the view data.
 *
 * @implements ArrayAccess<string, mixed>
 * @implements IteratorAggregate<string, mixed>
 */
class View implements ArrayAccess, Countable, IteratorAggregate, JsonSerializable, Stringable
{
    /** @var array<string, mixed> */
    protected array $data;

    protected ViewContext $context;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        protected ViewFactory $factory,
        protected string $name,
        protected string $path,
        array $data = [],
    ) {
        $this->data = $data;
        $this->context = new ViewContext($factory);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function with(array $data): static
    {
        $new = clone $this;
        $new->data = array_merge($this->data, $data);

        return $new;
    }

    /**
     * The surrounding view's variables, for @include: what was given to this
     * view wins over a variable of the same name outside it.
     *
     * @param array<string, mixed> $data
     */
    public function inherit(array $data): static
    {
        $new = clone $this;
        $new->data = array_merge($data, $this->data);

        return $new;
    }

    /**
     * Share the sections/stacks of an outer view (used for @extends and @include).
     */
    public function withContext(ViewContext $context): static
    {
        $new = clone $this;
        $new->context = $context;

        return $new;
    }

    public function context(): ViewContext
    {
        return $this->context;
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }

    public function render(): string
    {
        $compiled = $this->factory->compiledPath($this->path);
        $__env = $this->factory;
        $__ctx = $this->context;
        $__view = $this;
        $__data = array_merge($this->factory->shared(), $this->data);

        $level = ob_get_level();
        ob_start();

        try {
            (static function (string $__compiledPath) use ($__env, $__ctx, $__view, $__data): void {
                extract($__data, EXTR_SKIP);
                require $__compiledPath;
            })($compiled);
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            throw new ViewException("Error rendering view [{$this->name}]: {$e->getMessage()}", 0, $e);
        }

        $content = '';

        while (ob_get_level() > $level) {
            $content = (string) ob_get_clean() . $content;
        }

        return $content;
    }

    public function __toString(): string
    {
        return $this->render();
    }

    public function jsonSerialize(): mixed
    {
        return $this->data;
    }

    public function count(): int
    {
        return count($this->data);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->data);
    }

    public function offsetExists(mixed $offset): bool
    {
        return is_string($offset) && array_key_exists($offset, $this->data);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return is_string($offset) ? ($this->data[$offset] ?? null) : null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (is_string($offset)) {
            $this->data[$offset] = $value;
        }
    }

    public function offsetUnset(mixed $offset): void
    {
        if (is_string($offset)) {
            unset($this->data[$offset]);
        }
    }
}
