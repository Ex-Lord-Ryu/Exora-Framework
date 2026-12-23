<?php

declare(strict_types=1);

namespace Exora\Ai\Structured;

/**
 * Minimal JSON Schema validator for structured output (subset: type, required,
 * properties, items, enum, minimum/maximum, minLength/maxLength).
 */
class SchemaValidator
{
    /**
     * @param array<string, mixed> $schema
     * @return list<string> list of error messages (empty when valid)
     */
    public static function validate(mixed $value, array $schema, string $path = '$'): array
    {
        $errors = [];
        $type = $schema['type'] ?? null;

        if (is_string($type) && !self::matchesType($value, $type)) {
            return ["{$path}: expected {$type}"];
        }

        if (isset($schema['enum']) && is_array($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            $errors[] = "{$path}: must be one of " . implode(', ', array_map(static fn (mixed $v): string => (string) json_encode($v), $schema['enum']));
        }

        if (is_array($value)) {
            if ($type === 'object' || isset($schema['properties'])) {
                $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
                $required = is_array($schema['required'] ?? null) ? $schema['required'] : [];

                foreach ($required as $key) {
                    if (is_string($key) && !array_key_exists($key, $value)) {
                        $errors[] = "{$path}.{$key}: is required";
                    }
                }

                foreach ($properties as $key => $propertySchema) {
                    if (is_string($key) && array_key_exists($key, $value) && is_array($propertySchema)) {
                        $errors = [...$errors, ...self::validate($value[$key], $propertySchema, "{$path}.{$key}")];
                    }
                }

                if (($schema['additionalProperties'] ?? true) === false) {
                    foreach (array_keys($value) as $key) {
                        if (!array_key_exists($key, $properties)) {
                            $errors[] = "{$path}.{$key}: is not allowed";
                        }
                    }
                }
            } elseif ($type === 'array' && isset($schema['items']) && is_array($schema['items'])) {
                foreach ($value as $index => $item) {
                    $errors = [...$errors, ...self::validate($item, $schema['items'], "{$path}[{$index}]")];
                }
            }
        }

        if (is_string($value)) {
            if (isset($schema['minLength']) && mb_strlen($value) < (int) $schema['minLength']) {
                $errors[] = "{$path}: must be at least {$schema['minLength']} characters";
            }

            if (isset($schema['maxLength']) && mb_strlen($value) > (int) $schema['maxLength']) {
                $errors[] = "{$path}: must be at most {$schema['maxLength']} characters";
            }
        }

        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && $value < (float) $schema['minimum']) {
                $errors[] = "{$path}: must be >= {$schema['minimum']}";
            }

            if (isset($schema['maximum']) && $value > (float) $schema['maximum']) {
                $errors[] = "{$path}: must be <= {$schema['maximum']}";
            }
        }

        return $errors;
    }

    protected static function matchesType(mixed $value, string $type): bool
    {
        return match ($type) {
            'object' => is_array($value) && ($value === [] || !array_is_list($value)),
            'array' => is_array($value) && array_is_list($value),
            'string' => is_string($value),
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'null' => $value === null,
            default => true,
        };
    }
}
