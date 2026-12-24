<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;

class MakeNotificationCommand extends GeneratorCommand
{
    protected string $name = 'make:notification';

    protected string $description = 'Create a notification class';

    protected string $stub = 'notification';

    protected function location(Input $input): array
    {
        return ['app/Notifications', 'App\\Notifications'];
    }

    protected function after(Input $input, Output $output, string $class): void
    {
        $output->writeln("notify(\$user, new {$class}());");
    }
}
