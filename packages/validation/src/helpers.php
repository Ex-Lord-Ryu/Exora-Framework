<?php

declare(strict_types=1);

use Exora\Core\Application;
use Exora\Http\Exception\ValidationException;
use Exora\Validation\Factory;
use Exora\Validation\Validator;

if (!function_exists('validator')) {
    /**
     * Create a validator for the given data and rules.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $rules
     * @param array<string, string> $messages
     * @param array<string, string> $attributes
     */
    function validator(array $data, array $rules, array $messages = [], array $attributes = []): Validator
    {
        $app = Application::getInstance();

        if ($app === null || !$app->has(Factory::class)) {
            throw new RuntimeException('Validation factory is not available. Register ValidationServiceProvider.');
        }

        $factory = $app->make(Factory::class);

        if (!$factory instanceof Factory) {
            throw new RuntimeException('Validation factory is not available.');
        }

        return $factory->make($data, $rules, $messages, $attributes);
    }
}

if (!function_exists('validate')) {
    /**
     * Validate data and return the validated subset, throwing ValidationException on failure.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $rules
     * @param array<string, string> $messages
     * @param array<string, string> $attributes
     * @return array<string, mixed>
     */
    function validate(array $data, array $rules, array $messages = [], array $attributes = []): array
    {
        $validator = validator($data, $rules, $messages, $attributes);

        if ($validator->fails()) {
            throw new ValidationException('The given data was invalid.', $validator->errors()->toArray());
        }

        return $validator->validated();
    }
}
