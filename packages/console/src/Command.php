<?php

declare(strict_types=1);

namespace Exora\Console;

abstract class Command
{
    protected string $name = '';

    protected string $description = '';

    /** @var list<string> */
    protected array $aliases = [];

    public function name(): string
    {
        return $this->name;
    }

    public function description(): string
    {
        return $this->description;
    }

    /**
     * @return list<string>
     */
    public function aliases(): array
    {
        return $this->aliases;
    }

    abstract public function handle(Input $input, Output $output): int;

    /**
     * @param list<string> $header
     * @param list<list<string|int|float|null>> $rows
     */
    public function table(Output $output, array $header, array $rows): void
    {
        $output->table($header, $rows);
    }
}
