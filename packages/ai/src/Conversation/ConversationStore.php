<?php

declare(strict_types=1);

namespace Exora\Ai\Conversation;

/**
 * Storage contract for conversations. Implementations can be in-memory
 * (tests), database-backed, or file-based.
 */
interface ConversationStore
{
    /**
     * @return list<array<string, mixed>> messages (Message::toArray() shape)
     */
    public function messages(string $conversationId): array;

    /**
     * @param array<string, mixed> $message
     */
    public function append(string $conversationId, array $message): void;

    /**
     * @param array<string, mixed> $metadata
     */
    public function create(string $conversationId, array $metadata = []): void;

    public function exists(string $conversationId): bool;

    public function delete(string $conversationId): void;

    /**
     * @return list<string>
     */
    public function conversations(): array;
}
