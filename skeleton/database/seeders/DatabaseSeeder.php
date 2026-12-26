<?php

namespace Database\Seeders;

use Exora\Auth\Hash;
use Exora\Database\DB;
use Exora\Database\Seeder;

/**
 * Run with: php exora db:seed
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // The sample account is for developer machines only.
        if (config('app.env') !== 'local') {
            echo __('A sample account is only created when APP_ENV=local.') . PHP_EOL;

            return;
        }

        $email = 'demo@example.com';

        if (DB::table('users')->where('email', '=', $email)->first() !== null) {
            echo __('The account :email already exists.', ['email' => $email]) . PHP_EOL;

            return;
        }

        // Random password: there is no default one to guess.
        $password = bin2hex(random_bytes(6));
        $now = date('Y-m-d H:i:s');

        DB::table('users')->insert([
            'name' => __('Sample Account'),
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'admin',
            'email_verified_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        echo __('Sample account created. Email: :email  Password: :password', ['email' => $email, 'password' => $password]) . PHP_EOL;
    }
}
