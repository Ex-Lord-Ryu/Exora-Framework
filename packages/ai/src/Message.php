<?php

declare(strict_types=1);

namespace Exora\Ai;

use InvalidArgumentException;

/**
 * A single message in a conversation.
 */
class Message
{
    public const ROLE_USER = 'user';
    public const ROLE_ASSISTANT = 'assistant';
    public const ROLE_TOOL = 'tool';
    public const ROLE_SYSTEM = 'system';

    /**
     * @param list<ToolCall> $toolCalls
     * @param list<array<string, mixed>> $blocks the provider's own content
     *     blocks, replayed as they came; not stored with a conversation
     */
    public function __construct(
        public string $role,
        public string $content = '',
        public ?string $toolCallId = null,
        public ?string $name = null,
        public array $toolCalls = [],
        public bool $isError = false,
        public array $blocks = [],
    ) {
        if (!in_array($role, [self::ROLE_USER, self::ROLE_ASSISTANT, self::ROLE_TOOL, self::ROLE_SYSTEM], true)) {
            throw new InvalidArgumentException("Invalid message role [{$role}].");
        }
    }

    public static function user(string $content): self
    {
        return new self(self::ROLE_USER, $content);
    }

    /**
     * @param list<ToolCall> $toolCalls
     * @param list<array<string, mixed>> $blocks
     */
    public static function assistant(string $content = '', array $toolCalls = [], array $blocks = []): self
    {
        return new self(self::ROLE_ASSISTANT, $content, toolCalls: $toolCalls, blocks: $blocks);
    }

    public static function toolResult(string $toolCallId, string $content, string $name = '', bool $isError = false): self
    {
        return new self(self::ROLE_TOOL, $content, $toolCallId, $name, [], $isError);
    }

    public static function system(string $content): self
    {
        return new self(self::ROLE_SYSTEM, $content);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'role' => $this->role,
            'content' => $this->content,
        ];

        if ($this->toolCallId !== null) {
            $data['tool_call_id'] = $this->toolCallId;
        }

        if ($this->name !== null) {
            $data['name'] = $this->name;
        }

        if ($this->toolCalls !== []) {
            $data['tool_calls'] = array_map(static fn (ToolCall $call): array => $call->toArray(), $this->toolCalls);
        }

        if ($this->isError) {
            $data['is_error'] = true;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $toolCalls = [];

        foreach ((array) ($data['tool_calls'] ?? []) as $call) {
            if (is_array($call)) {
                /** @var array{id?: string, name?: string, arguments?: array<string, mixed>} $call */
                $toolCalls[] = ToolCall::fromArray($call);
            }
        }

        return new self(
            (string) ($data['role'] ?? self::ROLE_USER),
            (string) ($data['content'] ?? ''),
            isset($data['tool_call_id']) ? (string) $data['tool_call_id'] : null,
            isset($data['name']) ? (string) $data['name'] : null,
            $toolCalls,
            (bool) ($data['is_error'] ?? false),
        );
    }
}
