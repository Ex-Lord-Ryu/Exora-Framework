<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Database\Connection;

/**
 * "Remember me" tokens, one row per device:
 *   id, user_id, token_hash (unique), password_hash, expires_at
 *
 * Only a hash of the token is stored. The row also pins the password it was
 * issued under, so changing the password ends every remembered login.
 */
class RememberTokens
{
    public function __construct(
        protected Connection $connection,
        protected string $table = 'remember_tokens',
        protected int $days = 30,
    ) {
    }

    /**
     * @return string the plain token, to be kept only in the user's cookie
     */
    public function issue(Authenticatable $user): string
    {
        $token = bin2hex(random_bytes(32));

        $this->connection->table($this->table)->where('expires_at', '<=', time())->delete();
        $this->connection->table($this->table)->insert([
            'user_id' => $user->getAuthIdentifier(),
            'token_hash' => hash('sha256', $token),
            'password_hash' => hash('sha256', $user->getAuthPassword()),
            'expires_at' => time() + $this->days * 86400,
        ]);

        return $token;
    }

    /**
     * The user a token belongs to, or null when it is unknown, expired, or was
     * issued before the password changed.
     */
    public function user(string $token, UserProvider $provider): ?Authenticatable
    {
        $row = $this->connection->table($this->table)->where('token_hash', '=', hash('sha256', $token))->first();

        if ($row === null || (int) $row['expires_at'] <= time()) {
            return null;
        }

        $user = $provider->retrieveById($row['user_id']);

        if ($user === null || !hash_equals((string) $row['password_hash'], hash('sha256', $user->getAuthPassword()))) {
            return null;
        }

        return $user;
    }

    public function forget(string $token): void
    {
        $this->connection->table($this->table)->where('token_hash', '=', hash('sha256', $token))->delete();
    }

    public function lifetimeInSeconds(): int
    {
        return $this->days * 86400;
    }
}
