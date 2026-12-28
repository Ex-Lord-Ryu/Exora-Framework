<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Str;

class MakeCommandCommand extends GeneratorCommand
{
    protected string $name = 'make:command';

    protected string $description = 'Create a console command (--command=app:name)';

    protected ?array $accepts = ['command', 'model'];

    protected string $stub = 'command';

    protected function location(Input $input): array
    {
        return ['app/Console/Commands', 'App\\Console\\Commands'];
    }

    protected function replacements(Input $input, string $class): array
    {
        return ['command' => $this->command($input, $class)];
    }

    protected function after(Input $input, Output $output, string $class): void
    {
        $output->writeln('php exora ' . $this->command($input, $class));
    }

    private function command(Input $input, string $class): string
    {
        $command = $input->option('command');

        if (is_string($command) && preg_match('/^[a-z0-9]+([:-][a-z0-9]+)*$/', $command) === 1) {
            return $command;
        }

        return 'app:' . str_replace('_', '-', Str::snake($class));
    }
}
