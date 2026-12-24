<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;

class MakeFactoryCommand extends GeneratorCommand
{
    protected string $name = 'make:factory';

    protected string $description = 'Create a model factory (--model=Name)';

    protected string $stub = 'factory';

    protected string $suffix = 'Factory';

    protected function location(Input $input): array
    {
        return ['database/factories', 'Database\\Factories'];
    }

    protected function replacements(Input $input, string $class): array
    {
        return ['model' => $this->modelName($input, $class)];
    }

    protected function after(Input $input, Output $output, string $class): void
    {
        $composer = app()->basePath('composer.json');

        // Projects made before factories do not autoload the folder yet.
        if (is_file($composer) && !str_contains((string) file_get_contents($composer), 'Database\\\\Factories\\\\')) {
            $line = '"Database\\\\Factories\\\\": "database/factories/"';
            $output->writeln(Locale::choose(
                "Tambahkan {$line} ke autoload.psr-4 di composer.json, lalu jalankan: composer dump-autoload",
                "Add {$line} to autoload.psr-4 in composer.json, then run: composer dump-autoload",
            ));
        }
    }
}
