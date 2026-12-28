<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Console\Support\FileWriter;
use Exora\Console\Support\Stub;
use Exora\Console\Support\Stubs;
use Exora\Core\Application;
use Exora\Core\Support\Str;

class MakeToolCommand extends Command
{
    protected string $name = 'make:tool';

    protected string $description = 'Create a new AI tool class';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $name = $input->argument(0);

        if (!is_string($name) || $name === '') {
            $output->error('Usage: php exora make:tool <Name>');

            return 1;
        }

        $app = Application::getInstance();

        if ($app === null) {
            $output->error('Application has not been bootstrapped.');

            return 1;
        }

        $class = str_ends_with($name, 'Tool') ? $name : $name . 'Tool';
        $path = $app->basePath('app/Ai/Tools/' . $class . '.php');

        if (is_file($path)) {
            $output->error("Tool already exists: {$path}");

            return 1;
        }

        $content = Stub::render(Stubs::get('tool'), [
            'namespace' => 'App\\Ai\\Tools',
            'class' => $class,
            'tool' => Str::snake(substr($class, 0, -4)),
        ]);

        FileWriter::write($path, $content);
        $output->success("Tool created: {$path}");

        return 0;
    }
}
