<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Database\Connection;

/**
 * API tokens with a name, a list of what they may do, and an end date. An
 * account can have several; only a hash of each is stored.
 */
class ApiTokens
{
    private ?bool $ready = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly string $table = 'api_tokens',
    ) {
    }

    /**
     * False until the migration of the api_tokens table has run.
     */
    public function available(): bool
    {
        return $this->ready ??= $this->connection->getSchemaBuilder()->hasTable($this->table);
    }

    /**
     * The token itself, shown this once.
     *
     * @param list<string> $abilities "*" means everything
     * @param int|null     $days      null = until it is revoked
     */
    public function issue(int|string $userId, string $name, array $abilities = ['*'], ?int $days = null): string
    {
        $plain = bin2hex(random_bytes(32));

        $this->connection->table($this->table)->insert([
            'user_id' => $userId,
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'abilities' => implode(',', $abilities),
            'expires_at' => $days === null ? null : date('Y-m-d H:i:s', time() + $days * 86400),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $plain;
    }

    /**
     * Null for a token that is unknown or past its date.
     *
     * @return array{user_id: int|string, abilities: list<string>}|null
     */
    public function find(#[\SensitiveParameter] string $plain): ?array
    {
        $row = $this->connection->table($this->table)->where('token_hash', '=', hash('sha256', $plain))->first();

        if ($row === null || (is_string($row['expires_at']) && strtotime($row['expires_at']) <= time())) {
            return null;
        }

        // Once a minute is enough to tell which tokens are still in use.
        if (!is_string($row['last_used_at']) || strtotime($row['last_used_at']) < time() - 60) {
            $this->connection->table($this->table)->where('id', '=', $row['id'])->update(['last_used_at' => date('Y-m-d H:i:s')]);
        }

        return [
            'user_id' => $row['user_id'],
            'abilities' => array_values(array_filter(explode(',', (string) $row['abilities']))),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function of(int|string $userId): array
    {
        return array_values($this->connection->table($this->table)->where('user_id', '=', $userId)->orderBy('id')->get());
    }

    public function revoke(int $id): bool
    {
        return $this->connection->table($this->table)->where('id', '=', $id)->delete() > 0;
    }

    public function revokeAll(int|string $userId): void
    {
        if ($this->available()) {
            $this->connection->table($this->table)->where('user_id', '=', $userId)->delete();
        }
    }
}
