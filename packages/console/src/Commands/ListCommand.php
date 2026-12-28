<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Application;
use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;

class ListCommand extends Command
{
    protected string $name = 'list';

    protected string $description = 'List all available commands';

    protected ?array $accepts = ['version', 'V'];

    public function __construct(protected Application $app)
    {
    }

    public function handle(Input $input, Output $output): int
    {
        $output->writeln($this->app->getName() . ' ' . $this->app->getVersion());
        $output->newLine();

        $rows = [];

        foreach ($this->app->commands() as $name => $command) {
            $rows[] = [$name, $command->description()];
        }

        usort($rows, static fn (array $a, array $b): int => strcmp((string) $a[0], (string) $b[0]));

        $output->table(['Command', 'Description'], $rows);

        return 0;
    }
}
