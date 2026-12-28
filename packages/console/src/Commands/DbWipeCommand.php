<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;

class DbWipeCommand extends DatabaseCommand
{
    protected string $name = 'db:wipe';

    protected string $description = 'Drop all tables and views';

    protected ?array $accepts = ['force'];

    public function handle(Input $input, Output $output): int
    {
        if ($this->refused($input, $output, 'Dropping all tables')) {
            return 1;
        }

        $dropped = $this->manager()->connection()->getSchemaBuilder()->dropAllTables();
        $output->success("Dropped {$dropped} table(s).");

        return 0;
    }
}
