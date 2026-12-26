<?php

declare(strict_types=1);

namespace Exora\Console;

use Exora\Database\DatabaseHint;
use Throwable;

class Application
{
    /** @var array<string, Command> */
    protected array $commands = [];

    /** @var array<string, string> alias => command name */
    protected array $aliases = [];

    public function __construct(
        protected string $name = 'Exora',
        protected string $version = '1.5.0',
    ) {
        $this->add(new Commands\ListCommand($this));
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function add(Command $command): void
    {
        $this->commands[$command->name()] = $command;

        foreach ($command->aliases() as $alias) {
            $this->aliases[$alias] = $command->name();
        }
    }

    public function find(string $name): ?Command
    {
        if (isset($this->commands[$name])) {
            return $this->commands[$name];
        }

        if (isset($this->aliases[$name])) {
            return $this->commands[$this->aliases[$name]] ?? null;
        }

        return null;
    }

    /**
     * @return array<string, Command>
     */
    public function commands(): array
    {
        return $this->commands;
    }

    /**
     * @param list<string>|null $argv
     */
    public function run(?array $argv = null, ?Output $output = null): int
    {
        $argv ??= $_SERVER['argv'] ?? [];
        $output ??= new Output();

        /** @var list<string> $argv */
        $tokens = array_slice($argv, 1);
        $commandName = 'list';

        if ($tokens !== [] && !str_starts_with($tokens[0], '-')) {
            $commandName = array_shift($tokens);
        }

        $command = $this->find($commandName);

        if ($command === null) {
            $output->error("Command [{$commandName}] is not defined.");

            return 1;
        }

        $input = new Input(['exora', ...$tokens]);

        try {
            return $command->handle($input, $output);
        } catch (Throwable $e) {
            $output->error($e->getMessage());

            if ($e instanceof \PDOException && class_exists(DatabaseHint::class)) {
                $hint = DatabaseHint::for($e->getMessage(), '');

                if ($hint !== null) {
                    $output->writeln($hint);
                }
            }

            return 1;
        }
    }
}
