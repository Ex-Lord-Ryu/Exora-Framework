<?php

declare(strict_types=1);

namespace Exora\Auth;

use SensitiveParameter;

/**
 * Password hashing helpers built on PHP's password_hash (Argon2id when available).
 */
class Hash
{
    public static function algorithm(): string
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }

    public static function make(#[SensitiveParameter] string $password): string
    {
        return password_hash($password, self::algorithm());
    }

    public static function check(#[SensitiveParameter] string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, self::algorithm());
    }
}
