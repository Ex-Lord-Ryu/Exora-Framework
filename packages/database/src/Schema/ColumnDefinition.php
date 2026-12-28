<?php

declare(strict_types=1);

namespace Exora\Database\Schema;

class ColumnDefinition
{
    public bool $nullable = false;

    public mixed $default = null;

    public bool $hasDefault = false;

    public bool $autoIncrement = false;

    public bool $unsigned = false;

    public bool $primary = false;

    public bool $unique = false;

    public bool $index = false;

    public bool $useCurrent = false;

    public ?string $after = null;

    public bool $change = false;

    /** @var array{table: string, column: string, onDelete: ?string, onUpdate: ?string}|null */
    public ?array $references = null;

    /**
     * @param list<mixed> $parameters e.g. [255] for string, [8, 2] for decimal, [['a', 'b']] for enum
     */
    public function __construct(
        public string $name,
        public string $type,
        public array $parameters = [],
    ) {
    }

    /**
     * In Schema::table(): redefine this existing column. Say everything it
     * should be, nullable and default included.
     */
    public function change(): static
    {
        $this->change = true;

        return $this;
    }

    public function nullable(bool $value = true): static
    {
        $this->nullable = $value;

        return $this;
    }

    public function default(mixed $value): static
    {
        $this->default = $value;
        $this->hasDefault = true;

        return $this;
    }

    public function autoIncrement(): static
    {
        $this->autoIncrement = true;

        return $this;
    }

    public function unsigned(): static
    {
        $this->unsigned = true;

        return $this;
    }

    public function primary(): static
    {
        $this->primary = true;

        return $this;
    }

    public function unique(): static
    {
        $this->unique = true;

        return $this;
    }

    public function index(): static
    {
        $this->index = true;

        return $this;
    }

    public function useCurrent(): static
    {
        $this->useCurrent = true;
        $this->hasDefault = true;

        return $this;
    }

    public function after(string $column): static
    {
        $this->after = $column;

        return $this;
    }

    public function references(string $column = 'id'): static
    {
        $this->references ??= ['table' => '', 'column' => $column, 'onDelete' => null, 'onUpdate' => null];
        $this->references['column'] = $column;

        return $this;
    }

    public function on(string $table): static
    {
        $this->references ??= ['table' => '', 'column' => 'id', 'onDelete' => null, 'onUpdate' => null];
        $this->references['table'] = $table;

        return $this;
    }

    public function constrained(?string $table = null): static
    {
        $guess = $table ?? (\Exora\Core\Support\Str::plural(str_replace('_id', '', $this->name)));
        $this->references('id')->on($guess);
        $this->index = true;

        return $this;
    }

    public function cascadeOnDelete(): static
    {
        $this->references ??= ['table' => '', 'column' => 'id', 'onDelete' => null, 'onUpdate' => null];
        $this->references['onDelete'] = 'cascade';

        return $this;
    }

    public function nullOnDelete(): static
    {
        $this->references ??= ['table' => '', 'column' => 'id', 'onDelete' => null, 'onUpdate' => null];
        $this->references['onDelete'] = 'set null';

        return $this;
    }

    public function onDelete(string $action): static
    {
        $this->references ??= ['table' => '', 'column' => 'id', 'onDelete' => null, 'onUpdate' => null];
        $this->references['onDelete'] = strtolower($action);

        return $this;
    }

    public function onUpdate(string $action): static
    {
        $this->references ??= ['table' => '', 'column' => 'id', 'onDelete' => null, 'onUpdate' => null];
        $this->references['onUpdate'] = strtolower($action);

        return $this;
    }
}
