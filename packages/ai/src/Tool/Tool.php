<?php

declare(strict_types=1);

namespace Exora\Ai\Tool;

use Exora\Ai\AiException;
use Exora\Ai\Structured\SchemaValidator;

/**
 * A PHP function the model may call. The model's arguments are untrusted:
 * validate them against the declared schema and check user permissions before
 * touching any data.
 */
abstract class Tool
{
    abstract public function name(): string;

    abstract public function description(): string;

    /**
     * JSON schema for the arguments object.
     *
     * @return array<string, mixed>
     */
    abstract public function parameters(): array;

    /**
     * Execute the tool. Return a string or JSON-serialisable value.
     *
     * @param array<string, mixed> $arguments
     */
    abstract public function handle(array $arguments): mixed;

    /**
     * Whether this tool changes or deletes data and therefore requires user
     * confirmation before it runs.
     */
    public function requiresConfirmation(): bool
    {
        return false;
    }

    /**
     * Validate arguments against the declared schema. Returns an error message
     * or null when valid.
     *
     * @param array<string, mixed> $arguments
     */
    public function validateArguments(array $arguments): ?string
    {
        $schema = $this->parameters();
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $required = is_array($schema['required'] ?? null) ? $schema['required'] : [];

        foreach ($required as $key) {
            if (!is_string($key)) {
                continue;
            }

            if (!array_key_exists($key, $arguments) || $arguments[$key] === null) {
                return "Missing required argument [{$key}] for tool [" . $this->name() . '].';
            }
        }

        foreach ($arguments as $key => $value) {
            if (!is_string($key) || !isset($properties[$key])) {
                continue;
            }

            $property = $properties[$key];
            $type = is_array($property) ? ($property['type'] ?? null) : null;

            $valid = match ($type) {
                'string' => is_string($value),
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'array' => is_array($value) && array_is_list($value),
                'object' => is_array($value),
                default => true,
            };

            if (!$valid) {
                return "Argument [{$key}] for tool [" . $this->name() . "] must be of type {$type}.";
            }
        }

        // Everything else the schema says: ranges, enum, nested values.
        $errors = SchemaValidator::validate($arguments, ['type' => 'object'] + $schema);

        return $errors === [] ? null : 'Invalid arguments for tool [' . $this->name() . ']: ' . implode('; ', $errors) . '.';
    }

    /**
     * Canonical definition used by providers and the agent.
     *
     * @return array{name: string, description: string, parameters: array<string, mixed>}
     */
    public function toDefinition(): array
    {
        return [
            'name' => $this->name(),
            'description' => $this->description(),
            'parameters' => $this->parameters(),
        ];
    }

    /**
     * Execute with validation; throws on invalid arguments.
     *
     * @param array<string, mixed> $arguments
     */
    public function execute(array $arguments): mixed
    {
        $error = $this->validateArguments($arguments);

        if ($error !== null) {
            throw new AiException($error);
        }

        return $this->handle($arguments);
    }
}
