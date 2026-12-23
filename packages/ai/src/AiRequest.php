<?php

declare(strict_types=1);

namespace Exora\Ai;

/**
 * A request sent to a provider: messages, optional system prompt, model,
 * tools, and generation parameters.
 */
class AiRequest
{
    /**
     * @param list<Message> $messages
     * @param list<array<string, mixed>> $tools tool definitions in canonical form (see Tool::toDefinition())
     * @param array<string, mixed> $options provider-specific options (temperature, max_tokens, ...)
     * @param array<string, mixed>|null $responseSchema JSON schema for structured output
     */
    public function __construct(
        public array $messages = [],
        public ?string $model = null,
        public string $system = '',
        public array $tools = [],
        public array $options = [],
        public ?array $responseSchema = null,
    ) {
    }

    public function withSystem(string $system): static
    {
        $clone = clone $this;
        $clone->system = $system;

        return $clone;
    }

    public function withModel(?string $model): static
    {
        $clone = clone $this;
        $clone->model = $model;

        return $clone;
    }

    /**
     * @param list<Message> $messages
     */
    public function withMessages(array $messages): static
    {
        $clone = clone $this;
        $clone->messages = $messages;

        return $clone;
    }

    /**
     * @param list<array<string, mixed>> $tools
     */
    public function withTools(array $tools): static
    {
        $clone = clone $this;
        $clone->tools = $tools;

        return $clone;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function withOptions(array $options): static
    {
        $clone = clone $this;
        $clone->options = array_merge($this->options, $options);

        return $clone;
    }
}
