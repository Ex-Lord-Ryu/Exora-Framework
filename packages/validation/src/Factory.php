<?php

declare(strict_types=1);

namespace Exora\Validation;

use Exora\Database\DatabaseManager;

/**
 * Creates validators and holds globally registered custom rules.
 */
class Factory
{
    /** @var array<string, \Closure> */
    protected array $extensions = [];

    public function __construct(
        protected ?DatabaseManager $db = null,
        protected string $locale = 'en',
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $rules
     * @param array<string, string> $messages
     * @param array<string, string> $attributes
     */
    public function make(array $data, array $rules, array $messages = [], array $attributes = []): Validator
    {
        $validator = new Validator($data, $rules, $messages, $attributes, $this->db, $this->locale);

        foreach ($this->extensions as $name => $handler) {
            $validator->extend($name, $handler);
        }

        return $validator;
    }

    /**
     * Register a custom rule usable in rule strings.
     *
     * @param \Closure $handler fn(string $attribute, mixed $value, list<string> $parameters, Validator $validator): bool
     */
    public function extend(string $name, \Closure $handler): void
    {
        $this->extensions[$name] = $handler;
    }

    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }
}
