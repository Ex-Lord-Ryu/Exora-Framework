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

class MakePdfCommand extends Command
{
    protected string $name = 'make:pdf';

    protected string $description = 'Create a new PDF template class';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $class = $input->argument(0);

        if (!is_string($class) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $class) !== 1) {
            $output->error('Usage: php exora make:pdf <Name>');

            return 1;
        }

        $app = Application::getInstance();

        if ($app === null) {
            $output->error('Application has not been bootstrapped.');

            return 1;
        }

        $path = $app->basePath('app/Pdf/' . $class . '.php');

        if (is_file($path)) {
            $output->error("PDF template already exists: {$path}");

            return 1;
        }

        FileWriter::write($path, Stub::render(Stubs::get('pdf'), ['namespace' => 'App\\Pdf', 'class' => $class]));
        $output->success("PDF template created: {$path}");

        return 0;
    }
}
