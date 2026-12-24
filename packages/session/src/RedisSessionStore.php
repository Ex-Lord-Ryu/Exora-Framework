<?php

declare(strict_types=1);

namespace Exora\Session;

use Exora\Redis\Client;

/**
 * Sessions in Redis, so every server of an application sees the same logins.
 * Redis removes expired ones itself.
 */
class RedisSessionStore implements SessionStore
{
    /**
     * @param int $lifetime minutes a session stays valid without activity
     */
    public function __construct(private readonly Client $redis, private readonly int $lifetime = 120)
    {
    }

    public function read(string $id): array
    {
        $stored = $this->redis->command('GET', $this->key($id));

        if (!is_string($stored)) {
            return [];
        }

        // Activity keeps the session alive.
        $this->redis->command('EXPIRE', $this->key($id), max(1, $this->lifetime * 60));
        $data = json_decode($stored, true);

        return is_array($data) ? $data : [];
    }

    public function write(string $id, array $data, int $lifetime): void
    {
        $this->redis->command('SET', $this->key($id), json_encode($data, JSON_THROW_ON_ERROR), 'EX', max(1, $lifetime * 60));
    }

    public function destroy(string $id): void
    {
        $this->redis->command('DEL', $this->key($id));
    }

    public function gc(int $lifetime): void
    {
    }

    /**
     * The id itself is not stored: a list of keys must not be a list of logins.
     */
    private function key(string $id): string
    {
        return $this->redis->prefix() . 'session:' . hash('sha256', $id);
    }
}
