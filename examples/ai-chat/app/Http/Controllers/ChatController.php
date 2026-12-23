<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Ai\Agents\SupportAgent;
use Exora\Ai\AiManager;
use Exora\Ai\Conversation\ConversationStore;
use Exora\Ai\Provider\FakeProvider;
use Exora\Ai\ToolCall;
use Exora\Http\Request;
use Exora\Http\Response;

class ChatController
{
    public function __construct(
        protected AiManager $ai,
        protected ConversationStore $store,
    ) {
    }

    /**
     * POST /chat  { "message": "...", "conversation_id": "optional" }
     */
    public function send(Request $request): array
    {
        $data = $request->validate([
            'message' => 'required|string|max:4000',
            'conversation_id' => 'nullable|string|max:64',
        ]);

        $conversationId = (string) ($data['conversation_id'] ?? 'conv-' . bin2hex(random_bytes(8)));
        $agent = SupportAgent::make()->provider($this->provider());

        $conversation = new \Exora\Ai\Conversation\Conversation($this->store, $conversationId, $agent);
        $result = $conversation->send((string) $data['message']);

        return [
            'conversation_id' => $conversationId,
            'reply' => $result->text,
            'steps' => $result->steps,
            'tool_calls' => array_map(static fn (array $call): array => [
                'name' => $call['name'],
                'arguments' => $call['arguments'],
                'error' => $call['error'],
            ], $result->toolCalls),
            'usage' => $result->usage,
        ];
    }

    /**
     * GET /chat/{id}/history
     */
    public function history(string $id): array
    {
        $conversation = new \Exora\Ai\Conversation\Conversation($this->store, $id);

        return [
            'conversation_id' => $id,
            'messages' => array_map(static fn ($message): array => $message->toArray(), $conversation->history()),
        ];
    }

    /**
     * POST /chat/stream  (SSE text/event-stream)
     */
    public function stream(Request $request): Response
    {
        $message = (string) $request->input('message', '');
        $conversationId = (string) $request->input('conversation_id', 'stream-' . bin2hex(random_bytes(8)));
        $agent = SupportAgent::make()->provider($this->provider());

        $conversation = new \Exora\Ai\Conversation\Conversation($this->store, $conversationId, $agent);

        $chunks = (function () use ($conversation, $message): \Generator {
            // Tools make true token-streaming non-trivial; for this example we
            // stream the final answer as one event after the tool loop finishes.
            $result = $conversation->send($message);

            yield 'data: ' . json_encode(['type' => 'text', 'text' => $result->text], JSON_THROW_ON_ERROR) . "\n\n";
            yield 'data: ' . json_encode(['type' => 'done', 'conversation_id' => $conversation->id(), 'usage' => $result->usage], JSON_THROW_ON_ERROR) . "\n\n";
            yield "data: [DONE]\n\n";
        })();

        return Response::eventStream($chunks);
    }

    protected function provider(): \Exora\Ai\Contracts\AiProvider
    {
        // In "fake" mode script a deterministic tool-calling reply so the
        // example works without API keys or network access.
        if ($this->ai->getDefaultProvider() === 'fake') {
            $provider = new FakeProvider();
            $provider->respondWithToolCalls([new ToolCall('call_1', 'check_order_status', ['order_id' => 1001])]);
            $provider->respondWith('Pesanan 1001 Anda sedang dikirim dan diperkirakan tiba 25 Desember 2026.');

            return $provider;
        }

        return $this->ai->provider();
    }
}
