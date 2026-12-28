<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;

class MigrateRefreshCommand extends DatabaseCommand
{
    protected string $name = 'migrate:refresh';

    protected string $description = 'Roll back and migrate again (--step=N, --seed)';

    protected ?array $accepts = ['step', 'seed', 'seeder', 'force'];

    public function handle(Input $input, Output $output): int
    {
        if ($this->refused($input, $output, 'Rolling back')) {
            return 1;
        }

        $steps = $input->option('step');
        $each = static fn (string $name, float $seconds) => $output->task($name, $seconds);

        if (is_string($steps)) {
            $this->migrator()->rollback((int) $steps, $each);
        } else {
            $this->migrator()->rollback(PHP_INT_MAX, $each);
        }

        $this->runMigrations($output);

        return $input->hasOption('seed') || $input->hasOption('seeder') ? $this->seed($output, $input->option('seeder')) : 0;
    }
}
