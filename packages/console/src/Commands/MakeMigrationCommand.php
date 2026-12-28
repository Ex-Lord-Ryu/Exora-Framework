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

class MakeMigrationCommand extends Command
{
    protected string $name = 'make:migration';

    protected string $description = 'Create a new migration file';

    protected ?array $accepts = ['create', 'table', 'model'];

    public function handle(Input $input, Output $output): int
    {
        $name = $input->argument(0);

        if (!is_string($name) || $name === '') {
            $output->error('Usage: php exora make:migration <name> [--create=table]');

            return 1;
        }

        $create = $input->option('create');
        $change = $input->option('table');
        $stub = 'migration';

        // "create_posts_table" names the table "posts"; "Post" does too.
        // "add_stock_to_products_table" changes the table "products".
        if (is_string($create) && $create !== '') {
            $table = $create;
        } elseif (is_string($change) && $change !== '') {
            $table = $change;
            $stub = 'migration.table';
        } elseif (preg_match('/^create_(\w+?)_table$/', Str::snake($name), $match) === 1) {
            $table = $match[1];
        } elseif (preg_match('/^(?:add|remove|drop|change|rename|update)_\w*?_(?:to|from|in|on)_(\w+?)(?:_table)?$/', Str::snake($name), $match) === 1) {
            $table = $match[1];
            $stub = 'migration.table';
        } else {
            $table = Str::plural(Str::snake($name));
        }

        $file = date('Y_m_d_His') . '_' . Str::snake($name) . '.php';
        $path = app()->basePath('database/migrations/' . $file);

        $content = Stub::render(Stubs::get($stub), [
            'table' => $table,
        ]);

        FileWriter::write($path, $content);
        $output->success("Migration created: {$path}");

        return 0;
    }
}
