<?php

declare(strict_types=1);

namespace Exora\Core\Crypto;

use RuntimeException;
use SensitiveParameter;

/**
 * Authenticated encryption built on libsodium (XChaCha20-Poly1305 via
 * sodium_crypto_secretbox). Keys are 32 random bytes, base64 encoded.
 */
class Encrypter
{
    protected string $key;

    public function __construct(#[SensitiveParameter] string $key)
    {
        $decoded = base64_decode($key, true);

        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('Encryption key must be a base64-encoded 32-byte key.');
        }

        $this->key = $decoded;
    }

    public static function generateKey(): string
    {
        return base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
    }

    /**
     * Encrypt a serializable value into a URL-safe base64 payload (nonce + ciphertext).
     */
    public function encrypt(mixed $value): string
    {
        $plaintext = serialize($value);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = sodium_crypto_secretbox($plaintext, $nonce, $this->key);

        return base64_encode($nonce . $ciphertext);
    }

    /**
     * Decrypt a payload produced by encrypt(). Returns null when the payload is
     * tampered with or invalid.
     */
    public function decrypt(string $payload): mixed
    {
        $raw = base64_decode($payload, true);

        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }

        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, $this->key);

        if ($plaintext === false) {
            return null;
        }

        $value = @unserialize($plaintext, ['allowed_classes' => true]);

        return $value === false && $plaintext !== serialize(false) ? null : $value;
    }

    public function decryptOrFail(string $payload): mixed
    {
        $raw = base64_decode($payload, true);

        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new RuntimeException('Unable to decrypt payload: invalid format.');
        }

        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, $this->key);

        if ($plaintext === false) {
            throw new RuntimeException('Unable to decrypt payload: authentication failed.');
        }

        return unserialize($plaintext, ['allowed_classes' => true]);
    }
}
