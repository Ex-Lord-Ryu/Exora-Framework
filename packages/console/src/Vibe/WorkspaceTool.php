<?php

declare(strict_types=1);

namespace Exora\Console\Vibe;

use Exora\Ai\Tool\Tool;

/**
 * A tool made from a function. A refusal is told to the model, so it can do
 * something else.
 */
class WorkspaceTool extends Tool
{
    /**
     * @param array<string, string> $arguments name => description; all text
     * @param \Closure(array<string, string>): string $run
     * @param list<string> $optional
     */
    public function __construct(
        private readonly string $name,
        private readonly string $description,
        private readonly array $arguments,
        private readonly \Closure $run,
        private readonly array $optional = [],
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function parameters(): array
    {
        $properties = [];

        foreach ($this->arguments as $name => $description) {
            $properties[$name] = ['type' => 'string', 'description' => $description];
        }

        return [
            'type' => 'object',
            'properties' => $properties === [] ? new \stdClass() : $properties,
            'required' => array_values(array_diff(array_keys($this->arguments), $this->optional)),
        ];
    }

    public function validateArguments(array $arguments): ?string
    {
        foreach (array_keys($this->arguments) as $name) {
            if (!in_array($name, $this->optional, true) && !is_string($arguments[$name] ?? null)) {
                return "Argument [{$name}] is required and must be text.";
            }
        }

        return null;
    }

    public function handle(array $arguments): mixed
    {
        try {
            return ($this->run)(array_map('strval', array_filter($arguments, 'is_scalar')));
        } catch (\RuntimeException $e) {
            return "Error: {$e->getMessage()}";
        }
    }
}
