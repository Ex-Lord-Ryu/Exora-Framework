<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Database\Connection;

/**
 * Proof that an account owns its e-mail address: a link that works once and
 * only for a limited time, kept like a password reset token. The users table
 * needs a nullable "email_verified_at" column.
 *
 * Off unless config "auth.verify_email" is true.
 */
class EmailVerification
{
    public function __construct(
        protected Connection $connection,
        protected PasswordResetTokens $tokens,
        protected bool $enabled = false,
        protected string $users = 'users',
    ) {
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function isVerified(Authenticatable $user): bool
    {
        // Read from the table: the signed-in object may be older.
        $row = $this->connection->table($this->users)->where('id', '=', $user->getAuthIdentifier())->first();

        return ($row['email_verified_at'] ?? null) !== null;
    }

    /**
     * @return string the token of the link, to be sent only to that address
     */
    public function issue(string $email): string
    {
        return $this->tokens->issue($email);
    }

    /**
     * Use the link up. The token must belong to the address the user has now.
     */
    public function verify(Authenticatable $user, string $token): bool
    {
        $row = $this->connection->table($this->users)->where('id', '=', $user->getAuthIdentifier())->first();
        $email = (string) ($row['email'] ?? '');

        if ($email === '' || !$this->tokens->consume($email, $token)) {
            return false;
        }

        $this->markVerified($user);

        return true;
    }

    public function markVerified(Authenticatable $user): void
    {
        $this->connection->table($this->users)
            ->where('id', '=', $user->getAuthIdentifier())
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => date('Y-m-d H:i:s')]);
    }

    /**
     * Unverified again, after the address changed.
     */
    public function reset(Authenticatable $user): void
    {
        $this->connection->table($this->users)
            ->where('id', '=', $user->getAuthIdentifier())
            ->update(['email_verified_at' => null]);
    }

    public function lifetimeInMinutes(): int
    {
        return $this->tokens->lifetimeInMinutes();
    }
}
