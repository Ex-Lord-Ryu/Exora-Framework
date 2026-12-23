<?php

declare(strict_types=1);

namespace Exora\Session;

interface SessionStore
{
    /**
     * @return array<string, mixed>
     */
    public function read(string $id): array;

    /**
     * @param array<string, mixed> $data
     */
    public function write(string $id, array $data, int $lifetime): void;

    public function destroy(string $id): void;

    public function gc(int $lifetime): void;
}
