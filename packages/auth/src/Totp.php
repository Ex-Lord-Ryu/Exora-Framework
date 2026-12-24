<?php

declare(strict_types=1);

namespace Exora\Auth;

/**
 * Time-based one-time passwords (RFC 6238) as authenticator apps make them:
 * SHA-1, six digits, a new one every 30 seconds.
 */
class Totp
{
    public const PERIOD = 30;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * @return string 160 random bits in base32, what the apps expect
     */
    public static function secret(): string
    {
        $secret = '';

        for ($i = 0; $i < 32; $i++) {
            $secret .= self::ALPHABET[random_int(0, 31)];
        }

        return $secret;
    }

    public static function code(#[\SensitiveParameter] string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $number = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * The time step the code belongs to, or null. One step either side is
     * accepted, for clocks that are a little off.
     */
    public static function match(#[\SensitiveParameter] string $secret, string $code, ?int $time = null): ?int
    {
        $now = intdiv($time ?? time(), self::PERIOD);

        foreach ([$now, $now - 1, $now + 1] as $step) {
            if (hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /**
     * What the QR code holds.
     */
    public static function uri(#[\SensitiveParameter] string $secret, string $account, string $issuer): string
    {
        $issuer = str_replace(':', ' ', $issuer);

        return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account)
            . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer);
    }

    private static function decode(string $secret): string
    {
        $bits = '';

        foreach (str_split(strtoupper($secret)) as $char) {
            $value = strpos(self::ALPHABET, $char);

            if ($value === false) {
                throw new \InvalidArgumentException('The secret is not base32.');
            }

            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }

        $bytes = '';

        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $bytes .= chr((int) bindec($byte));
            }
        }

        return $bytes;
    }
}
