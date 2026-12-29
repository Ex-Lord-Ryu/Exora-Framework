<?php

declare(strict_types=1);

namespace Exora\Core\Support;

/**
 * Stands in for null, so optional($user)->name is null instead of an error.
 */
class Optional
{
    public function __get(string $name): mixed
    {
        return null;
    }

    public function __isset(string $name): bool
    {
        return false;
    }

    /**
     * @param array<mixed> $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        return null;
    }
}
