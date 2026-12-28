<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;

/**
 * Who may open the admin pages. The first administrator can only be named here.
 *
 *   php exora admin:add someone@example.com
 *   php exora admin:remove someone@example.com
 */
class AdminCommand extends DatabaseCommand
{

    protected ?array $accepts = [];

    public function __construct(private readonly bool $grant = true)
    {
        $this->name = $grant ? 'admin:add' : 'admin:remove';
        $this->description = $grant ? 'Make an account an administrator: admin:add <email>' : 'Take the administrator role away: admin:remove <email>';
    }

    public function handle(Input $input, Output $output): int
    {
        $email = strtolower(trim((string) $input->argument(0)));
        $connection = $this->manager()->connection();
        $table = (string) $this->app()->config('auth.table', 'users');

        if (!$connection->getSchemaBuilder()->hasColumn($table, 'role')) {
            $output->error(Locale::choose(
                'Tabel pengguna belum punya kolom "role". Jalankan php exora migrate, atau lihat panduan upgrade.',
                'The users table has no "role" column. Run php exora migrate, or see the upgrade guide.',
            ));

            return 1;
        }

        $user = $email === '' ? null : $connection->table($table)->where('email', '=', $email)->first();

        if ($user === null) {
            $output->error(Locale::choose('Tidak ada akun dengan email itu.', 'There is no account with that email.'));

            return 1;
        }

        $connection->table($table)->where('id', '=', $user['id'])->update(['role' => $this->grant ? 'admin' : 'user']);
        $output->success($this->grant
            ? Locale::choose("{$email} sekarang admin.", "{$email} is now an administrator.")
            : Locale::choose("{$email} bukan admin lagi.", "{$email} is no longer an administrator."));

        return 0;
    }
}
