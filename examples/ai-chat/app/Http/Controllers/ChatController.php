<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Ai\Agents\SupportAgent;
use Exora\Ai\AiManager;
use Exora\Ai\Conversation\Conversation;
use Exora\Ai\Conversation\DatabaseConversationStore;
use Exora\Ai\Provider\FakeProvider;
use Exora\Ai\ToolCall;
use Exora\Http\Exception\NotFoundHttpException;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\Session\Session;

class ChatController
{
    public function __construct(
        protected AiManager $ai,
        protected DatabaseConversationStore $store,
        protected Session $session,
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

        $conversationId = $this->resolveConversation($data['conversation_id'] ?? null);
        $agent = SupportAgent::make()->provider($this->provider());

        $conversation = new Conversation($this->store, $conversationId, $agent);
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
        $this->authorizeConversation($id);
        $conversation = new Conversation($this->store, $id);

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
        $conversationId = $this->resolveConversation($request->input('conversation_id'));
        $agent = SupportAgent::make()->provider($this->provider());

        $conversation = new Conversation($this->store, $conversationId, $agent);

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

    /**
     * Start a new conversation owned by this visitor, or continue one they own.
     * The server chooses new ids; a client cannot claim one.
     */
    protected function resolveConversation(mixed $id): string
    {
        if (is_string($id) && $id !== '') {
            $this->authorizeConversation($id);

            return $id;
        }

        $id = 'conv-' . bin2hex(random_bytes(16));
        $this->store->create($id, ['owner' => $this->owner()]);

        return $id;
    }

    /**
     * Knowing an id is not permission. Answer 404 so ids cannot be probed.
     * With user accounts, store and compare the user id instead.
     */
    protected function authorizeConversation(string $id): void
    {
        $owner = $this->store->metadata($id)['owner'] ?? null;

        if (!is_string($owner) || !hash_equals($owner, $this->owner())) {
            throw new NotFoundHttpException('Conversation not found.');
        }
    }

    protected function owner(): string
    {
        $owner = $this->session->get('chat_owner');

        if (!is_string($owner)) {
            $owner = bin2hex(random_bytes(16));
            $this->session->put('chat_owner', $owner);
        }

        return $owner;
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
