<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;

class MakeTestCommand extends GeneratorCommand
{
    protected string $name = 'make:test';

    protected string $description = 'Create a test (--unit: without the application)';

    protected ?array $accepts = ['unit', 'model'];

    protected string $suffix = 'Test';

    protected function location(Input $input): array
    {
        $kind = $input->hasOption('unit') ? 'Unit' : 'Feature';

        return ["tests/{$kind}", "Tests\\{$kind}"];
    }

    protected function stubName(Input $input): string
    {
        return $input->hasOption('unit') ? 'test.unit' : 'test.feature';
    }
}
