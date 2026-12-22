<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Database\Migrations\Migrator;

class MigrateRollbackCommand extends DatabaseCommand
{
    protected string $name = 'migrate:rollback';

    protected string $description = 'Roll back the last database migration batch';

    public function handle(Input $input, Output $output): int
    {
        $steps = $input->option('step');
        $steps = is_string($steps) ? (int) $steps : null;

        $rolledBack = $this->migrator()->rollback($steps);

        if ($rolledBack === []) {
            $output->info('Nothing to rollback.');

            return 0;
        }

        foreach ($rolledBack as $migration) {
            $output->writeln("Rolled back: {$migration}");
        }

        $output->success(count($rolledBack) . ' migration(s) rolled back.');

        return 0;
    }

    protected function migrator(): Migrator
    {
        return new Migrator(
            $this->manager()->connection(),
            $this->app()->basePath('database' . DIRECTORY_SEPARATOR . 'migrations'),
        );
    }
}
