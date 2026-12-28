<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;
use Exora\Database\Migrations\Migrator;

class MigrateStatusCommand extends DatabaseCommand
{
    protected string $name = 'migrate:status';

    protected string $description = 'Show the status of each migration';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $migrator = new Migrator(
            $this->manager()->connection(),
            $this->app()->basePath('database' . DIRECTORY_SEPARATOR . 'migrations'),
        );

        $migrations = $migrator->status();

        if ($migrations === []) {
            $output->info('No migrations found.');

            return 0;
        }

        foreach ($migrations as $status) {
            $status['ran']
                ? $output->row($status['migration'], Locale::choose('SUDAH', 'RAN'), '32;1', '[' . $status['batch'] . ']')
                : $output->row($status['migration'], Locale::choose('BELUM', 'PENDING'), '33;1');
        }

        return 0;
    }
}
