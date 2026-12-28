<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Console\Support\FileWriter;
use Exora\Console\Support\Stub;
use Exora\Console\Support\Stubs;

class MakeSeederCommand extends Command
{
    protected string $name = 'make:seeder';

    protected string $description = 'Create a new seeder class';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $name = $input->argument(0);

        if (!is_string($name) || $name === '') {
            $output->error('Usage: php exora make:seeder <Name>');

            return 1;
        }

        $class = str_ends_with($name, 'Seeder') ? $name : $name . 'Seeder';
        $path = app()->basePath('database/seeders/' . $class . '.php');

        if (is_file($path)) {
            $output->error("Seeder already exists: {$path}");

            return 1;
        }

        $content = Stub::render(Stubs::get('seeder'), ['class' => $class]);

        FileWriter::write($path, $content);
        $output->success("Seeder created: {$path}");

        return 0;
    }
}
