<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Core\Crypto\Encrypter;
use Exora\Database\Connection;

/**
 * A second step at login: a code from an authenticator app, or one of the
 * backup codes. One row per user:
 *   id, user_id, secret, codes, last_step, confirmed_at
 *
 * The secret is encrypted with APP_KEY, backup codes are only kept as hashes,
 * and every code works once.
 */
class TwoFactor
{
    private const BACKUP_CODES = 8;

    public function __construct(
        protected Connection $connection,
        #[\SensitiveParameter]
        protected string $key,
        protected bool $available = false,
        protected string $table = 'two_factor_secrets',
    ) {
    }

    /**
     * Whether people may turn it on (config "auth.two_factor"). Accounts that
     * already use it are asked for a code either way.
     */
    public function available(): bool
    {
        return $this->available;
    }

    public function enabled(Authenticatable $user): bool
    {
        return ($this->row($user)['confirmed_at'] ?? null) !== null;
    }

    /**
     * The secret to add to the app; the same one until it is confirmed.
     */
    public function setUp(Authenticatable $user): string
    {
        if ($this->enabled($user)) {
            throw new \RuntimeException('Two-factor authentication is already on.');
        }

        $pending = $this->pendingSecret($user);

        if ($pending !== null) {
            return $pending;
        }

        $secret = Totp::secret();
        $encrypted = $this->encrypter()->encrypt($secret);
        $this->disable($user);
        $this->connection->table($this->table)->insert([
            'user_id' => (string) $user->getAuthIdentifier(),
            'secret' => $encrypted,
            'last_step' => 0,
        ]);

        return $secret;
    }

    /**
     * A secret that was set up but not confirmed yet.
     */
    public function pendingSecret(Authenticatable $user): ?string
    {
        $row = $this->row($user);

        return $row === null || $row['confirmed_at'] !== null ? null : $this->decrypt($row);
    }

    /**
     * Turn it on, once a code proves the app has the secret.
     *
     * @return list<string>|null the backup codes, shown this once; null when
     *                           the code is wrong
     */
    public function confirm(Authenticatable $user, string $code): ?array
    {
        $secret = $this->pendingSecret($user);
        $step = $secret === null ? null : Totp::match($secret, trim($code));

        if ($step === null) {
            return null;
        }

        $this->query($user)->update(['confirmed_at' => date('Y-m-d H:i:s'), 'last_step' => $step]);

        return $this->newBackupCodes($user);
    }

    /**
     * Use a code up: from the app, or a backup code.
     */
    public function verify(Authenticatable $user, string $code): bool
    {
        $row = $this->row($user);

        if ($row === null || $row['confirmed_at'] === null) {
            return false;
        }

        $code = strtolower(str_replace([' ', '-'], '', trim($code)));

        if (preg_match('/^\d{6}$/', $code) === 1) {
            $secret = $this->decrypt($row);
            $step = $secret === null ? null : Totp::match($secret, $code);

            // A code seen over someone's shoulder must not work a second time.
            return $step !== null
                && $this->query($user)->where('last_step', '<', $step)->update(['last_step' => $step]) === 1;
        }

        $stored = (string) $row['codes'];
        $hashes = (array) json_decode($stored, true);
        $left = array_values(array_diff($hashes, [hash('sha256', $code)]));

        // The old list in the condition: two requests cannot both use one code.
        return count($left) < count($hashes)
            && $this->query($user)->where('codes', '=', $stored)->update(['codes' => json_encode($left, JSON_THROW_ON_ERROR)]) === 1;
    }

    /**
     * Replace the backup codes.
     *
     * @return list<string>
     */
    public function newBackupCodes(Authenticatable $user): array
    {
        $codes = [];
        $hashes = [];

        for ($i = 0; $i < self::BACKUP_CODES; $i++) {
            $code = bin2hex(random_bytes(5));
            $codes[] = substr($code, 0, 5) . '-' . substr($code, 5);
            $hashes[] = hash('sha256', $code);
        }

        $this->query($user)->update(['codes' => json_encode($hashes, JSON_THROW_ON_ERROR)]);

        return $codes;
    }

    public function disable(Authenticatable $user): void
    {
        $this->query($user)->delete();
    }

    private function query(Authenticatable $user): \Exora\Database\Query\Builder
    {
        return $this->connection->table($this->table)->where('user_id', '=', (string) $user->getAuthIdentifier());
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(Authenticatable $user): ?array
    {
        return $this->query($user)->first();
    }

    /**
     * Null when APP_KEY changed since: backup codes still work then.
     *
     * @param array<string, mixed> $row
     */
    private function decrypt(array $row): ?string
    {
        $secret = $this->encrypter()->decrypt((string) $row['secret']);

        return is_string($secret) ? $secret : null;
    }

    private function encrypter(): Encrypter
    {
        return new Encrypter(str_starts_with($this->key, 'base64:') ? substr($this->key, 7) : $this->key);
    }
}
