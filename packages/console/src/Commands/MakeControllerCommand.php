<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Console\Support\FileWriter;
use Exora\Console\Support\Stub;
use Exora\Console\Support\Stubs;

class MakeControllerCommand extends Command
{
    protected string $name = 'make:controller';

    protected string $description = 'Create a new controller class';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $name = $input->argument(0);

        if (!is_string($name) || $name === '') {
            $output->error('Usage: php exora make:controller <Name>');

            return 1;
        }

        $name = str_replace('\\', '/', trim($name, '/'));
        $segments = explode('/', $name);
        $class = array_pop($segments);

        if (!str_ends_with($class, 'Controller')) {
            $class .= 'Controller';
        }

        $subNamespace = $segments !== [] ? '\\' . implode('\\', $segments) : '';
        $path = app()->basePath('app/Http/Controllers' . ($segments !== [] ? '/' . implode('/', $segments) : '') . '/' . $class . '.php');

        if (is_file($path)) {
            $output->error("Controller already exists: {$path}");

            return 1;
        }

        $content = Stub::render(Stubs::get('controller'), [
            'namespace' => 'App\\Http\\Controllers' . $subNamespace,
            'class' => $class,
        ]);

        FileWriter::write($path, $content);
        $output->success("Controller created: {$path}");

        return 0;
    }
}
