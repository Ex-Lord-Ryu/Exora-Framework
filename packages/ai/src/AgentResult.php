<?php

declare(strict_types=1);

namespace Exora\Ai;

use Exora\Ai\Tool\Tool;

/**
 * Result of an agent run: final text, all tool calls made, usage and the
 * message history.
 */
class AgentResult
{
    /**
     * @param list<Message> $messages
     * @param list<array{name: string, arguments: array<string, mixed>, result: mixed, error: ?string}> $toolCalls
     * @param array<string, mixed> $usage
     */
    public function __construct(
        public string $text,
        public array $messages = [],
        public array $toolCalls = [],
        public array $usage = [],
        public string $finishReason = 'stop',
        public int $steps = 0,
        public ?string $conversationId = null,
    ) {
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
