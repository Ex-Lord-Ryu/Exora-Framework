<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Console\Support\FileWriter;
use Exora\Console\Support\Stub;
use Exora\Console\Support\Stubs;
use Exora\Core\Support\Str;

class MakeModelCommand extends Command
{
    protected string $name = 'make:model';

    protected string $description = 'Create a new model class';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $name = $input->argument(0);

        if (!is_string($name) || $name === '') {
            $output->error('Usage: php exora make:model <Name>');

            return 1;
        }

        $name = str_replace('\\', '/', trim($name, '/'));
        $segments = explode('/', $name);
        $class = array_pop($segments);
        $subNamespace = $segments !== [] ? '\\' . implode('\\', $segments) : '';

        $path = app()->basePath('app/Models' . ($segments !== [] ? '/' . implode('/', $segments) : '') . '/' . $class . '.php');

        if (is_file($path)) {
            $output->error("Model already exists: {$path}");

            return 1;
        }

        $content = Stub::render(Stubs::get('model'), [
            'namespace' => 'App\\Models' . $subNamespace,
            'class' => $class,
            'table' => Str::plural(Str::snake($class)),
        ]);

        FileWriter::write($path, $content);
        $output->success("Model created: {$path}");

        return 0;
    }
}
