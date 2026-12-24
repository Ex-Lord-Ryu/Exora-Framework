<?php

declare(strict_types=1);

namespace Exora\Database;

use Exora\Core\Support\Locale;

/**
 * What to do about a database error a new user is likely to hit.
 */
class DatabaseHint
{
    public static function for(string $message, string $driver): ?string
    {
        $has = static fn (string ...$parts): bool => array_filter(
            $parts,
            static fn (string $part): bool => stripos($message, $part) !== false,
        ) !== [];

        return match (true) {
            $has('could not find driver') => Locale::choose(
                "Aktifkan ekstensi pdo_{$driver} di php.ini (cek letaknya dengan: php --ini).",
                "Enable the pdo_{$driver} extension in php.ini (find it with: php --ini).",
            ),
            $has('[1045]', 'password authentication failed', 'no password supplied') => Locale::choose(
                'User atau password database salah. Periksa DB_USERNAME dan DB_PASSWORD di .env.',
                'Wrong database user or password. Check DB_USERNAME and DB_PASSWORD in .env.',
            ),
            $has('[1049]', 'Unknown database') || ($has('database "') && $has('does not exist')) => Locale::choose(
                'Database belum ada. Buat dulu databasenya, atau perbaiki DB_DATABASE di .env.',
                'The database does not exist. Create it first, or fix DB_DATABASE in .env.',
            ),
            $has('[2002]', 'Connection refused', 'could not connect to server', 'could not translate host') => Locale::choose(
                'Server database tidak bisa dihubungi. Pastikan sudah dinyalakan, lalu periksa DB_HOST dan DB_PORT.',
                'The database server cannot be reached. Make sure it is running, then check DB_HOST and DB_PORT.',
            ),
            $has('unable to open database file', 'readonly database') => Locale::choose(
                'File SQLite tidak bisa ditulis. Pastikan folder storage/ ada dan boleh ditulis.',
                'The SQLite file cannot be written. Make sure storage/ exists and is writable.',
            ),
            $has('no such table', '42S02', '42P01') => Locale::choose(
                'Tabel belum dibuat. Jalankan: php exora migrate',
                'The table does not exist yet. Run: php exora migrate',
            ),
            default => null,
        };
    }
}
