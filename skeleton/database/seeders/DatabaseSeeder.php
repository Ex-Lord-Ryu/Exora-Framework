<?php

declare(strict_types=1);

namespace Database\Seeders;

use Exora\Auth\Hash;
use Exora\Database\DB;
use Exora\Database\Seeder;

/**
 * Jalankan dengan: php exora db:seed
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Akun contoh hanya untuk komputer pengembang.
        if (config('app.env') !== 'local') {
            echo 'Akun contoh hanya dibuat bila APP_ENV=local.' . PHP_EOL;

            return;
        }

        $email = 'demo@example.com';

        if (DB::table('users')->where('email', '=', $email)->first() !== null) {
            echo "Akun {$email} sudah ada." . PHP_EOL;

            return;
        }

        // Password acak: tidak ada password bawaan yang bisa ditebak.
        $password = bin2hex(random_bytes(6));
        $now = date('Y-m-d H:i:s');

        DB::table('users')->insert([
            'name' => 'Akun Contoh',
            'email' => $email,
            'password' => Hash::make($password),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        echo "Akun contoh dibuat. Email: {$email}  Password: {$password}" . PHP_EOL;
    }
}
