<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;

class MakeRequestCommand extends GeneratorCommand
{
    protected string $name = 'make:request';

    protected string $description = 'Create a form request class';

    protected string $stub = 'request';

    protected string $suffix = 'Request';

    protected function location(Input $input): array
    {
        return ['app/Http/Requests', 'App\\Http\\Requests'];
    }
}
