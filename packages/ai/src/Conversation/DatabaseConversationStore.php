<?php

declare(strict_types=1);

namespace Exora\Ai\Conversation;

use Exora\Database\Connection;

/**
 * Database conversation store. Tables:
 *   ai_conversations (id string pk, metadata json nullable, created_at, updated_at)
 *   ai_messages (id integer pk, conversation_id string indexed, role string, content text,
 *                tool_call_id string nullable, name string nullable, tool_calls json nullable,
 *                is_error integer default 0, created_at)
 */
class DatabaseConversationStore implements ConversationStore
{
    public function __construct(
        protected Connection $connection,
        protected string $conversationsTable = 'ai_conversations',
        protected string $messagesTable = 'ai_messages',
    ) {
    }

    public function messages(string $conversationId): array
    {
        $rows = $this->connection->table($this->messagesTable)
            ->where('conversation_id', '=', $conversationId)
            ->orderBy('id', 'asc')
            ->get();

        $messages = [];

        foreach ($rows as $row) {
            $data = [
                'role' => (string) $row['role'],
                'content' => (string) ($row['content'] ?? ''),
            ];

            if (($row['tool_call_id'] ?? null) !== null) {
                $data['tool_call_id'] = (string) $row['tool_call_id'];
            }

            if (($row['name'] ?? null) !== null) {
                $data['name'] = (string) $row['name'];
            }

            if (($row['tool_calls'] ?? null) !== null) {
                $decoded = json_decode((string) $row['tool_calls'], true);
                $data['tool_calls'] = is_array($decoded) ? $decoded : [];
            }

            if ((int) ($row['is_error'] ?? 0) === 1) {
                $data['is_error'] = true;
            }

            $messages[] = $data;
        }

        return $messages;
    }

    public function append(string $conversationId, array $message): void
    {
        $toolCalls = $message['tool_calls'] ?? null;

        $this->connection->table($this->messagesTable)->insert([
            'conversation_id' => $conversationId,
            'role' => (string) ($message['role'] ?? 'user'),
            'content' => (string) ($message['content'] ?? ''),
            'tool_call_id' => isset($message['tool_call_id']) ? (string) $message['tool_call_id'] : null,
            'name' => isset($message['name']) ? (string) $message['name'] : null,
            'tool_calls' => is_array($toolCalls) && $toolCalls !== [] ? json_encode($toolCalls, JSON_THROW_ON_ERROR) : null,
            'is_error' => !empty($message['is_error']) ? 1 : 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        if ($this->exists($conversationId)) {
            $this->connection->table($this->conversationsTable)
                ->where('id', '=', $conversationId)
                ->update(['updated_at' => date('Y-m-d H:i:s')]);
        } else {
            $this->create($conversationId);
        }
    }

    public function create(string $conversationId, array $metadata = []): void
    {
        $now = date('Y-m-d H:i:s');

        $this->connection->table($this->conversationsTable)->insert([
            'id' => $conversationId,
            'metadata' => $metadata !== [] ? json_encode($metadata, JSON_THROW_ON_ERROR) : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function metadata(string $conversationId): array
    {
        $row = $this->connection->table($this->conversationsTable)->where('id', '=', $conversationId)->first();
        $decoded = json_decode((string) ($row['metadata'] ?? ''), true);

        return is_array($decoded) ? $decoded : [];
    }

    public function exists(string $conversationId): bool
    {
        return $this->connection->table($this->conversationsTable)->where('id', '=', $conversationId)->count() > 0;
    }

    public function delete(string $conversationId): void
    {
        $this->connection->table($this->messagesTable)->where('conversation_id', '=', $conversationId)->delete();
        $this->connection->table($this->conversationsTable)->where('id', '=', $conversationId)->delete();
    }

    public function conversations(): array
    {
        $rows = $this->connection->table($this->conversationsTable)->orderBy('updated_at', 'desc')->get();
        $ids = [];

        foreach ($rows as $row) {
            $ids[] = (string) $row['id'];
        }

        return $ids;
    }
}
