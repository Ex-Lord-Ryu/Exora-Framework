<?php

declare(strict_types=1);

namespace Exora\Http;

use Exora\Http\Exception\HttpException;

/**
 * The rules of one form, checked before the controller runs. Type-hint a
 * subclass in a controller method: a request that is not allowed gets 403, and
 * invalid input goes back to the form (or 422 for JSON).
 */
abstract class FormRequest
{
    private Request $request;

    /** @var array<string, string> */
    private array $routeParameters = [];

    /** @var array<string, mixed> */
    private array $validated = [];

    /**
     * @return array<string, mixed>
     */
    abstract public function rules(): array;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [];
    }

    /**
     * Field names as the messages should write them.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [];
    }

    /**
     * @param array<string, string> $routeParameters
     */
    final public function resolve(Request $request, array $routeParameters = []): static
    {
        $this->request = $request;
        $this->routeParameters = $routeParameters;

        // First, so that someone not allowed learns nothing about the rules.
        if (!$this->authorize()) {
            throw new HttpException(403, 'This action is unauthorized.');
        }

        $this->validated = $request->validate($this->rules(), $this->messages(), $this->attributes());

        return $this;
    }

    /**
     * Only the fields that have rules.
     *
     * @return ($key is null ? array<string, mixed> : mixed)
     */
    public function validated(?string $key = null, mixed $default = null): mixed
    {
        return $key === null ? $this->validated : ($this->validated[$key] ?? $default);
    }

    public function request(): Request
    {
        return $this->request;
    }

    /**
     * A part of the address, such as the "id" of /posts/{id}.
     */
    public function route(string $name): ?string
    {
        return $this->routeParameters[$name] ?? null;
    }
}
