<?php

declare(strict_types=1);

namespace Exora\Ai;

class AiResponse
{
    /**
     * @param list<ToolCall> $toolCalls
     * @param array<string, mixed> $usage token usage counters (input_tokens, output_tokens, ...)
     * @param array<string, mixed> $raw provider-specific raw payload
     */
    public function __construct(
        public string $content = '',
        public array $toolCalls = [],
        public string $finishReason = 'stop',
        public array $usage = [],
        public ?string $model = null,
        public ?string $id = null,
        public array $raw = [],
    ) {
    }

    public function hasToolCalls(): bool
    {
        return $this->toolCalls !== [];
    }

    public function text(): string
    {
        return $this->content;
    }

    public function inputTokens(): int
    {
        return (int) ($this->usage['input_tokens'] ?? 0);
    }

    public function outputTokens(): int
    {
        return (int) ($this->usage['output_tokens'] ?? 0);
    }
}
