<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Database\Migrations\Migrator;

class MigrateStatusCommand extends DatabaseCommand
{
    protected string $name = 'migrate:status';

    protected string $description = 'Show the status of each migration';

    public function handle(Input $input, Output $output): int
    {
        $migrator = new Migrator(
            $this->manager()->connection(),
            $this->app()->basePath('database' . DIRECTORY_SEPARATOR . 'migrations'),
        );

        $rows = [];

        foreach ($migrator->status() as $status) {
            $rows[] = [
                $status['migration'],
                $status['ran'] ? 'Yes' : 'No',
                $status['batch'] !== null ? (string) $status['batch'] : '-',
            ];
        }

        if ($rows === []) {
            $output->info('No migrations found.');

            return 0;
        }

        $output->table(['Migration', 'Ran', 'Batch'], $rows);

        return 0;
    }
}
