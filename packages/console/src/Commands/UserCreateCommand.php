<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Auth\Hash;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;

/**
 * php exora user:create <email> <name> [--role=admin] [--password=...]
 */
class UserCreateCommand extends DatabaseCommand
{
    protected string $description = 'Create an account: user:create <email> <name> [--role=admin]';

    protected ?array $accepts = ['role', 'password'];

    public function __construct()
    {
        $this->name = 'user:create';
    }

    public function handle(Input $input, Output $output): int
    {
        $email = strtolower(trim((string) $input->argument(0, '')));
        $name = trim((string) $input->argument(1, ''));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || $name === '') {
            $output->error('Usage: php exora user:create <email> "<name>" [--role=admin]');

            return 1;
        }

        $connection = $this->manager()->connection();
        $table = (string) $this->app()->config('auth.table', 'users');

        if ($connection->table($table)->where('email', '=', $email)->first() !== null) {
            $output->error(Locale::choose('Email itu sudah punya akun.', 'That email already has an account.'));

            return 1;
        }

        $given = $input->option('password');
        // Without one, a random password is made and shown this once.
        $password = is_string($given) && $given !== '' ? $given : bin2hex(random_bytes(8));

        if (strlen($password) < 8) {
            $output->error(Locale::choose('Password minimal 8 karakter.', 'The password needs at least 8 characters.'));

            return 1;
        }

        $now = date('Y-m-d H:i:s');
        $values = ['name' => $name, 'email' => $email, 'password' => Hash::make($password), 'created_at' => $now, 'updated_at' => $now];
        $schema = $connection->getSchemaBuilder();

        if ($schema->hasColumn($table, 'email_verified_at')) {
            $values['email_verified_at'] = $now;
        }

        if ($schema->hasColumn($table, 'role')) {
            $values['role'] = (string) ($input->option('role') ?: 'user');
        }

        $connection->table($table)->insert($values);
        $output->success($email . (isset($values['role']) ? ' (' . $values['role'] . ')' : ''));

        if ($password !== $given) {
            $output->writeln(Locale::choose('Password (hanya ditampilkan sekali): ', 'Password (shown only once): ') . $password);
        }

        return 0;
    }
}
