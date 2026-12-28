<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Console\Support\FileWriter;
use Exora\Console\Support\Stubs;

class AiTableCommand extends Command
{
    protected string $name = 'ai:table';

    protected string $description = 'Create the migration for saved AI conversations';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $directory = app()->basePath('database/migrations');

        if ((glob($directory . '/*_create_ai_tables.php') ?: []) !== []) {
            $output->error('The migration for the AI tables already exists.');

            return 1;
        }

        $path = $directory . '/' . date('Y_m_d_His') . '_create_ai_tables.php';
        FileWriter::write($path, Stubs::get('migration.ai'));
        $output->success("Migration created: {$path}");

        return 0;
    }
}
