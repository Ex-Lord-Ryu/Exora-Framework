<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Auth\TwoFactor;
use Exora\Auth\UserProvider;
use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;

/**
 * For someone who lost both their phone and their backup codes. Make sure it
 * really is them before running it.
 */
class TwoFactorDisableCommand extends Command
{
    protected string $name = 'two-factor:disable';

    protected string $description = 'Turn two-factor authentication off for one account: two-factor:disable <email>';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $email = strtolower(trim((string) $input->argument(0)));
        $users = app()->make(UserProvider::class);
        $twoFactor = app()->make(TwoFactor::class);

        if (!$users instanceof UserProvider || !$twoFactor instanceof TwoFactor) {
            throw new \RuntimeException('Accounts are not set up in this application.');
        }

        $user = $email === '' ? null : $users->retrieveByCredentials(['email' => $email]);

        if ($user === null) {
            $output->error(Locale::choose('Tidak ada akun dengan email itu.', 'There is no account with that email.'));

            return 1;
        }

        $twoFactor->disable($user);
        $output->success(Locale::choose("2FA dimatikan untuk {$email}.", "Two-factor authentication is off for {$email}."));

        return 0;
    }
}
