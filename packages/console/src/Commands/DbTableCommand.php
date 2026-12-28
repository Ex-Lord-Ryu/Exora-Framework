<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;

class DbTableCommand extends DatabaseCommand
{
    protected string $name = 'db:table';

    protected string $description = 'Inspect the columns of a database table';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $table = $input->argument(0);

        if (!is_string($table) || $table === '') {
            $output->error('Usage: php exora db:table <table>');

            return 1;
        }

        $schema = $this->manager()->connection()->getSchemaBuilder();

        if (!$schema->hasTable($table)) {
            $output->error("Table [{$table}] does not exist.");

            return 1;
        }

        $rows = [];

        foreach ($schema->getColumns($table) as $column) {
            $rows[] = [$column['name'], $column['type'], $column['nullable'] ? 'yes' : 'no', $column['default'] ?? ''];
        }

        $output->table(['Column', 'Type', 'Null', 'Default'], $rows);
        $indexes = array_map(
            static fn (array $index): array => [$index['name'], implode(', ', $index['columns']), $index['unique'] ? 'yes' : 'no'],
            $schema->getIndexes($table),
        );

        if ($indexes !== []) {
            $output->table(['Index', 'Columns', 'Unique'], $indexes);
        }

        $keys = array_map(
            static fn (array $key): array => [$key['column'], $key['on'] . '.' . $key['references']],
            $schema->getForeignKeys($table),
        );

        if ($keys !== []) {
            $output->table(['Foreign key', 'References'], $keys);
        }

        return 0;
    }
}
