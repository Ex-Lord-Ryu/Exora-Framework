<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Auth\ApiTokens;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;

/**
 * php exora token:create <email> <name> [--can=cars:read,cars:write] [--days=90]
 * php exora token:list <email>                  token:revoke <id>
 */
class TokenCommand extends DatabaseCommand
{
    private const DESCRIPTIONS = [
        'create' => 'Make an API token: token:create <email> <name> [--can=a,b] [--days=90]',
        'list' => 'Show the API tokens of an account: token:list <email>',
        'revoke' => 'End one API token: token:revoke <id>',
    ];

    protected ?array $accepts = ['can', 'days'];

    public function __construct(private readonly string $action)
    {
        $this->name = 'token:' . $action;
        $this->description = self::DESCRIPTIONS[$action];
    }

    public function handle(Input $input, Output $output): int
    {
        $connection = $this->manager()->connection();
        $tokens = new ApiTokens($connection);
        $first = trim((string) $input->argument(0, ''));

        if (!$tokens->available()) {
            $output->error(Locale::choose(
                'Tabel api_tokens belum ada. Jalankan php exora migrate, atau lihat panduan upgrade.',
                'There is no api_tokens table. Run php exora migrate, or see the upgrade guide.',
            ));

            return 1;
        }

        if ($this->action === 'revoke') {
            if (!ctype_digit($first) || !$tokens->revoke((int) $first)) {
                $output->error(Locale::choose('Tidak ada token dengan nomor itu.', 'There is no token with that number.'));

                return 1;
            }

            $output->success(Locale::choose('Token dicabut.', 'Token revoked.'));

            return 0;
        }

        $table = (string) $this->app()->config('auth.table', 'users');
        $user = $connection->table($table)->where('email', '=', strtolower($first))->first();

        if ($user === null) {
            $output->error(Locale::choose('Tidak ada akun dengan email itu.', 'There is no account with that email.'));

            return 1;
        }

        if ($this->action === 'list') {
            foreach ($tokens->of($user['id']) as $token) {
                $output->writeln(sprintf(
                    '#%d  %s  [%s]  %s: %s  %s: %s',
                    $token['id'],
                    $token['name'],
                    $token['abilities'],
                    Locale::choose('dipakai', 'used'),
                    $token['last_used_at'] ?? '-',
                    Locale::choose('berakhir', 'expires'),
                    $token['expires_at'] ?? '-',
                ));
            }

            return 0;
        }

        $name = trim((string) $input->argument(1, ''));
        $days = $input->option('days');

        if ($name === '' || ($days !== null && (!is_string($days) || !ctype_digit($days) || (int) $days < 1))) {
            $output->error('Usage: php exora ' . self::DESCRIPTIONS['create']);

            return 1;
        }

        $can = $input->option('can');
        $abilities = is_string($can) && $can !== '' ? array_values(array_filter(array_map('trim', explode(',', $can)))) : ['*'];
        $plain = $tokens->issue($user['id'], $name, $abilities, $days === null ? null : (int) $days);

        $output->writeln(Locale::choose('Token (hanya ditampilkan sekali): ', 'Token (shown only once): ') . $plain);

        return 0;
    }
}
