<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;

class MigrateCommand extends DatabaseCommand
{
    protected string $name = 'migrate';

    protected string $description = 'Run pending database migrations';

    protected ?array $accepts = ['seed', 'seeder', 'pretend', 'force'];

    public function handle(Input $input, Output $output): int
    {
        if ($input->hasOption('pretend')) {
            foreach ($this->migrator()->pretend() as $migration => $statements) {
                $output->comment($migration);

                foreach ($statements as $statement) {
                    $output->writeln('  ' . $statement);
                }
            }

            return 0;
        }

        $seed = $input->hasOption('seed') || $input->hasOption('seeder');

        // Asked before migrating, not halfway through.
        if ($seed && $this->refused($input, $output, 'Seeding')) {
            return 1;
        }

        $this->runMigrations($output);

        return $seed ? $this->seed($output, $input->option('seeder')) : 0;
    }
}
