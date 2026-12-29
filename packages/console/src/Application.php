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
        protected string $version = '1.11.0',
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
     * Commands close to a mistyped one, the closest first.
     *
     * @return list<string>
     */
    private function nearest(string $name): array
    {
        $found = [];

        foreach (array_keys($this->commands) as $known) {
            $distance = levenshtein($name, $known);

            if ($distance <= 2 || ($name !== '' && str_starts_with($known, $name . ':'))) {
                $found[$known] = $distance;
            }
        }

        asort($found);

        return array_slice(array_keys($found), 0, 3);
    }

    protected function help(Command $command, Output $output): void
    {
        $output->writeln("{$command->name()}  {$command->description()}");
        $options = $command->accepts();

        if ($options !== null && $options !== []) {
            $output->writeln('Options: ' . implode(' ', array_map(static fn (string $option): string => '--' . $option, $options)));
        }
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
            $near = $this->nearest($commandName);

            if ($near !== []) {
                $output->writeln('Did you mean: ' . implode(', ', $near) . '?');
            }

            return 1;
        }

        $input = new Input(['exora', ...$tokens]);

        // Asking for help must never run anything.
        if ($input->hasOption('help') || $input->hasOption('h')) {
            $this->help($command, $output);

            return 0;
        }

        $accepts = $command->accepts();

        if ($accepts !== null) {
            $unknown = array_diff(array_map('strval', array_keys($input->options())), $accepts, ['no-interaction', 'n']);

            if ($unknown !== []) {
                $output->error("Unknown option [--{$unknown[array_key_first($unknown)]}] for {$command->name()}.");
                $this->help($command, $output);

                return 1;
            }
        }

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
