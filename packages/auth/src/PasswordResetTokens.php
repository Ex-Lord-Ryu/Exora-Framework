<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Database\Connection;

/**
 * "Forgot password" tokens, one per address:
 *   id, email, token_hash, expires_at
 *
 * Only a hash of the token is stored, and a token works once.
 */
class PasswordResetTokens
{
    public function __construct(
        protected Connection $connection,
        protected string $table = 'password_reset_tokens',
        protected int $minutes = 60,
    ) {
    }

    /**
     * Replace any earlier token for this address.
     *
     * @return string the plain token, to be sent only to that address
     */
    public function issue(string $email): string
    {
        $token = bin2hex(random_bytes(32));

        $this->connection->table($this->table)->where('email', '=', $email)->delete();
        $this->connection->table($this->table)->where('expires_at', '<=', time())->delete();
        $this->connection->table($this->table)->insert([
            'email' => $email,
            'token_hash' => hash('sha256', $token),
            'expires_at' => time() + $this->minutes * 60,
        ]);

        return $token;
    }

    /**
     * Use a token up. True only for the one caller that removed it.
     */
    public function consume(string $email, string $token): bool
    {
        return $this->connection->table($this->table)
            ->where('email', '=', $email)
            ->where('token_hash', '=', hash('sha256', $token))
            ->where('expires_at', '>', time())
            ->delete() === 1;
    }

    public function lifetimeInMinutes(): int
    {
        return $this->minutes;
    }
}
