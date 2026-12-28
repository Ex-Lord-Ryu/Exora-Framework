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

class MakeJobCommand extends Command
{
    protected string $name = 'make:job';

    protected string $description = 'Create a new queued job class';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $name = $input->argument(0);

        if (!is_string($name) || $name === '') {
            $output->error('Usage: php exora make:job <Name>');

            return 1;
        }

        $app = Application::getInstance();

        if ($app === null) {
            $output->error('Application has not been bootstrapped.');

            return 1;
        }

        $class = str_ends_with($name, 'Job') ? $name : $name . 'Job';
        $path = $app->basePath('app/Jobs/' . $class . '.php');

        if (is_file($path)) {
            $output->error("Job already exists: {$path}");

            return 1;
        }

        $content = Stub::render(Stubs::get('job'), [
            'namespace' => 'App\\Jobs',
            'class' => $class,
        ]);

        FileWriter::write($path, $content);
        $output->success("Job created: {$path}");

        return 0;
    }
}
