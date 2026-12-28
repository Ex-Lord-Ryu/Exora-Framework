<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;

class MigrateFreshCommand extends DatabaseCommand
{
    protected string $name = 'migrate:fresh';

    protected string $description = 'Drop all tables and migrate again (--seed)';

    protected ?array $accepts = ['seed', 'seeder', 'force'];

    public function handle(Input $input, Output $output): int
    {
        if ($this->refused($input, $output, 'Dropping all tables')) {
            return 1;
        }

        $started = microtime(true);
        $dropped = $this->manager()->connection()->getSchemaBuilder()->dropAllTables();
        $output->task("Dropped {$dropped} table(s)", microtime(true) - $started);
        $this->runMigrations($output);

        return $input->hasOption('seed') || $input->hasOption('seeder') ? $this->seed($output, $input->option('seeder')) : 0;
    }
}
