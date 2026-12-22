<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Database\Migrations\Migrator;

class MigrateCommand extends DatabaseCommand
{
    protected string $name = 'migrate';

    protected string $description = 'Run pending database migrations';

    public function handle(Input $input, Output $output): int
    {
        $ran = $this->migrator()->run();

        if ($ran === []) {
            $output->info('Nothing to migrate.');

            return 0;
        }

        foreach ($ran as $migration) {
            $output->writeln("Migrated: {$migration}");
        }

        $output->success(count($ran) . ' migration(s) ran.');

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
