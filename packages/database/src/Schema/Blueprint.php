<?php

declare(strict_types=1);

namespace Exora\Database\Schema;

class Blueprint
{
    /** @var list<ColumnDefinition> */
    public array $columns = [];

    /** @var list<array{type: string, columns: list<string>, name: ?string}> */
    public array $commands = [];

    /** @var list<string> */
    public array $dropColumns = [];

    /** @var list<array{type: 'index'|'foreign', name: string}> */
    public array $drops = [];

    /** @var list<array{from: string, to: string}> */
    public array $renameColumns = [];

    public function __construct(public string $table, protected string $mode = 'create')
    {
    }

    public function isCreate(): bool
    {
        return $this->mode === 'create';
    }

    // ---------------------------------------------------------------------
    // Column types
    // ---------------------------------------------------------------------

    public function id(string $column = 'id'): ColumnDefinition
    {
        return $this->bigIncrements($column);
    }

    public function increments(string $column = 'id'): ColumnDefinition
    {
        return $this->addColumn($column, 'increments');
    }

    public function bigIncrements(string $column = 'id'): ColumnDefinition
    {
        return $this->addColumn($column, 'bigIncrements');
    }

    public function string(string $column, int $length = 255): ColumnDefinition
    {
        return $this->addColumn($column, 'string', [$length]);
    }

    public function text(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'text');
    }

    public function mediumText(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'mediumText');
    }

    public function longText(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'longText');
    }

    public function integer(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'integer');
    }

    public function bigInteger(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'bigInteger');
    }

    public function unsignedInteger(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'integer')->unsigned();
    }

    public function unsignedBigInteger(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'bigInteger')->unsigned();
    }

    public function foreignId(string $column): ColumnDefinition
    {
        return $this->unsignedBigInteger($column);
    }

    public function boolean(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'boolean');
    }

    public function float(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'float');
    }

    public function double(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'double');
    }

    public function decimal(string $column, int $total = 8, int $places = 2): ColumnDefinition
    {
        return $this->addColumn($column, 'decimal', [$total, $places]);
    }

    public function timestamp(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'timestamp');
    }

    public function datetime(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'datetime');
    }

    public function date(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'date');
    }

    public function time(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'time');
    }

    public function json(string $column): ColumnDefinition
    {
        return $this->addColumn($column, 'json');
    }

    /**
     * @param list<string> $values
     */
    public function enum(string $column, array $values): ColumnDefinition
    {
        return $this->addColumn($column, 'enum', [$values]);
    }

    // ---------------------------------------------------------------------
    // Convenience macros
    // ---------------------------------------------------------------------

    public function timestamps(): void
    {
        $this->timestamp('created_at')->nullable();
        $this->timestamp('updated_at')->nullable();
    }

    public function softDeletes(string $column = 'deleted_at'): void
    {
        $this->timestamp($column)->nullable()->index();
    }

    /**
     * @param string|list<string> $columns
     */
    public function index(string|array $columns, ?string $name = null): void
    {
        $this->commands[] = ['type' => 'index', 'columns' => $this->normalizeColumns($columns), 'name' => $name];
    }

    /**
     * @param string|list<string> $columns
     */
    public function unique(string|array $columns, ?string $name = null): void
    {
        $this->commands[] = ['type' => 'unique', 'columns' => $this->normalizeColumns($columns), 'name' => $name];
    }

    /**
     * @param string|list<string> $columns
     */
    public function primary(string|array $columns, ?string $name = null): void
    {
        $this->commands[] = ['type' => 'primary', 'columns' => $this->normalizeColumns($columns), 'name' => $name];
    }

    public function dropColumn(string ...$columns): void
    {
        foreach ($columns as $column) {
            $this->dropColumns[] = $column;
        }
    }

    /**
     * @param string|list<string> $index its columns, or its name
     */
    public function dropIndex(string|array $index): void
    {
        $this->drops[] = ['type' => 'index', 'name' => is_array($index) ? $this->keyName($index, 'index') : $index];
    }

    /**
     * @param string|list<string> $index its columns, or its name
     */
    public function dropUnique(string|array $index): void
    {
        $this->drops[] = ['type' => 'index', 'name' => is_array($index) ? $this->keyName($index, 'unique') : $index];
    }

    /**
     * @param string|list<string> $column the column that has the foreign key
     */
    public function dropForeign(string|array $column): void
    {
        $this->drops[] = ['type' => 'foreign', 'name' => $this->normalizeColumns($column)[0]];
    }

    /**
     * @param list<string> $columns
     */
    private function keyName(array $columns, string $type): string
    {
        return Grammars\Grammar::shorten($this->table . '_' . implode('_', $columns) . '_' . $type);
    }

    public function renameColumn(string $from, string $to): void
    {
        $this->renameColumns[] = ['from' => $from, 'to' => $to];
    }

    /**
     * @param list<mixed> $parameters
     */
    protected function addColumn(string $name, string $type, array $parameters = []): ColumnDefinition
    {
        $column = new ColumnDefinition($name, $type, $parameters);
        $this->columns[] = $column;

        return $column;
    }

    /**
     * @param string|list<string> $columns
     * @return list<string>
     */
    protected function normalizeColumns(string|array $columns): array
    {
        return array_values(is_array($columns) ? $columns : [$columns]);
    }

    public function hasColumn(string $name): bool
    {
        foreach ($this->columns as $column) {
            if ($column->name === $name) {
                return true;
            }
        }

        return false;
    }
}
