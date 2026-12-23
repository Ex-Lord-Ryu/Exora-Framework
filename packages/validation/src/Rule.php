<?php

declare(strict_types=1);

namespace Exora\Validation;

/**
 * Custom validation rule object.
 */
interface Rule
{
    /**
     * @param list<string> $parameters
     */
    public function passes(string $attribute, mixed $value, array $parameters, Validator $validator): bool;

    public function message(): string;
}
