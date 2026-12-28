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

class MakeMiddlewareCommand extends Command
{
    protected string $name = 'make:middleware';

    protected string $description = 'Create a new middleware class';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $name = $input->argument(0);

        if (!is_string($name) || $name === '') {
            $output->error('Usage: php exora make:middleware <Name>');

            return 1;
        }

        $app = Application::getInstance();

        if ($app === null) {
            $output->error('Application has not been bootstrapped.');

            return 1;
        }

        $class = str_ends_with($name, 'Middleware') ? $name : $name . 'Middleware';
        $path = $app->basePath('app/Http/Middleware/' . $class . '.php');

        if (is_file($path)) {
            $output->error("Middleware already exists: {$path}");

            return 1;
        }

        $content = Stub::render(Stubs::get('middleware'), [
            'namespace' => 'App\\Http\\Middleware',
            'class' => $class,
        ]);

        FileWriter::write($path, $content);
        $output->success("Middleware created: {$path}");

        return 0;
    }
}
