<?php

declare(strict_types=1);

namespace Exora\Session;

/**
 * In-memory session store (tests and stateless usage).
 */
class ArraySessionStore implements SessionStore
{
    /** @var array<string, array<string, mixed>> */
    protected array $sessions = [];

    public function read(string $id): array
    {
        return $this->sessions[$id] ?? [];
    }

    public function write(string $id, array $data, int $lifetime): void
    {
        $this->sessions[$id] = $data;
    }

    public function destroy(string $id): void
    {
        unset($this->sessions[$id]);
    }

    public function gc(int $lifetime): void
    {
        // Nothing to collect in memory.
    }
}
