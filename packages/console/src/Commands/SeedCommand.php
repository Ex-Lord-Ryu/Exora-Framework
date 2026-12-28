<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;

class SeedCommand extends DatabaseCommand
{
    protected string $name = 'db:seed';

    protected string $description = 'Run database/seeders/DatabaseSeeder.php, or --class=Name';

    protected ?array $accepts = ['class', 'force'];

    public function handle(Input $input, Output $output): int
    {
        if ($this->refused($input, $output, 'Seeding')) {
            return 1;
        }

        return $this->seed($output, $input->option('class'));
    }
}
