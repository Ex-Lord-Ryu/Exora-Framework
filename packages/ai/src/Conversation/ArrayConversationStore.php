<?php

declare(strict_types=1);

namespace Exora\Ai\Conversation;

/**
 * In-memory conversation store (tests, ephemeral chat).
 */
class ArrayConversationStore implements ConversationStore
{
    /** @var array<string, array{messages: list<array<string, mixed>>, metadata: array<string, mixed>}> */
    protected array $conversations = [];

    public function messages(string $conversationId): array
    {
        return $this->conversations[$conversationId]['messages'] ?? [];
    }

    public function append(string $conversationId, array $message): void
    {
        $this->conversations[$conversationId] ??= ['messages' => [], 'metadata' => []];
        $this->conversations[$conversationId]['messages'][] = $message;
    }

    public function create(string $conversationId, array $metadata = []): void
    {
        $this->conversations[$conversationId] ??= ['messages' => [], 'metadata' => $metadata];
    }

    public function exists(string $conversationId): bool
    {
        return isset($this->conversations[$conversationId]);
    }

    public function delete(string $conversationId): void
    {
        unset($this->conversations[$conversationId]);
    }

    public function conversations(): array
    {
        return array_keys($this->conversations);
    }

    /**
     * @return array<string, mixed>
     */
    public function metadata(string $conversationId): array
    {
        return $this->conversations[$conversationId]['metadata'] ?? [];
    }
}
