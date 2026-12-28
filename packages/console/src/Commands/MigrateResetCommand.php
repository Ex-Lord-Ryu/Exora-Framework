<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;

class MigrateResetCommand extends DatabaseCommand
{
    protected string $name = 'migrate:reset';

    protected string $description = 'Roll back all database migrations';

    protected ?array $accepts = ['force'];

    public function handle(Input $input, Output $output): int
    {
        if ($this->refused($input, $output, 'Rolling back')) {
            return 1;
        }

        $steps = $this->migrator()->reset();

        if ($steps === []) {
            $output->info('Nothing to rollback.');
        } else {
            $output->success(count($steps) . ' migration(s) rolled back.');
        }

        return 0;
    }
}
