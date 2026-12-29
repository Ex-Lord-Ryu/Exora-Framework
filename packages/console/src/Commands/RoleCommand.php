<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Auth\Permissions;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;

/**
 * php exora role:grant <role> <permission>...   role:revoke <role> <permission>...
 * php exora role:list                           role:assign <email> <role>
 */
class RoleCommand extends DatabaseCommand
{
    private const DESCRIPTIONS = [
        'grant' => 'Let a role do something: role:grant <role> <permission>...',
        'revoke' => 'Take permissions from a role: role:revoke <role> <permission>...',
        'list' => 'Show every role and what it may do',
        'assign' => 'Give an account a role: role:assign <email> <role>',
    ];

    public function __construct(private readonly string $action)
    {
        $this->name = 'role:' . $action;
        $this->description = self::DESCRIPTIONS[$action];
    }

    public function handle(Input $input, Output $output): int
    {
        $connection = $this->manager()->connection();
        $permissions = new Permissions($connection);

        if (!$connection->getSchemaBuilder()->hasTable('role_permissions')) {
            $output->error(Locale::choose(
                'Tabel role_permissions belum ada. Jalankan php exora migrate, atau lihat panduan upgrade.',
                'There is no role_permissions table. Run php exora migrate, or see the upgrade guide.',
            ));

            return 1;
        }

        if ($this->action === 'list') {
            foreach ($permissions->roles() as $role) {
                $can = $role === Permissions::ADMIN ? '*' : implode(', ', $permissions->of($role));
                $output->writeln($role . ': ' . ($can === '' ? '-' : $can));
            }

            return 0;
        }

        $arguments = $input->arguments();

        if (count($arguments) < 2) {
            $output->error('Usage: php exora ' . self::DESCRIPTIONS[$this->action]);

            return 1;
        }

        if ($this->action === 'assign') {
            $table = (string) $this->app()->config('auth.table', 'users');
            $email = strtolower(trim($arguments[0]));
            $role = $arguments[1];

            // A mistyped role would quietly give nothing.
            if (!in_array($role, $permissions->roles(), true)) {
                $output->error(Locale::choose("Peran [{$role}] belum ada. Buat dulu dengan role:grant.", "There is no role [{$role}]. Make it first with role:grant."));

                return 1;
            }

            $user = $connection->table($table)->where('email', '=', $email)->first();

            if ($user === null) {
                $output->error(Locale::choose('Tidak ada akun dengan email itu.', 'There is no account with that email.'));

                return 1;
            }

            $connection->table($table)->where('id', '=', $user['id'])->update(['role' => $role]);
            $output->success("{$email}: {$role}");

            return 0;
        }

        $role = array_shift($arguments);
        $this->action === 'grant' ? $permissions->grant($role, ...$arguments) : $permissions->revoke($role, ...$arguments);
        $output->success($role . ': ' . (implode(', ', $permissions->of($role)) ?: '-'));

        return 0;
    }
}
