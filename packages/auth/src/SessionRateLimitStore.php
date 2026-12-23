<?php

declare(strict_types=1);

namespace Exora\Auth;

interface SessionRateLimitStore
{
    public function get(string $key): mixed;

    public function put(string $key, mixed $value): void;

    public function forget(string $key): void;
}
