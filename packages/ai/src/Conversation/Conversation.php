<?php

declare(strict_types=1);

namespace Exora\Ai\Conversation;

use Exora\Ai\Agent;
use Exora\Ai\AgentResult;
use Exora\Ai\Contracts\AiProvider;
use Exora\Ai\Message;

/**
 * Multi-turn conversation wrapper: loads history from a store, runs an agent,
 * and persists both the user message and the assistant/tool messages.
 */
class Conversation
{
    public function __construct(
        protected ConversationStore $store,
        protected string $id,
        protected ?Agent $agent = null,
        protected ?AiProvider $provider = null,
    ) {
        if (!$store->exists($id)) {
            $store->create($id);
        }
    }

    public function id(): string
    {
        return $this->id;
    }

    public function store(): ConversationStore
    {
        return $this->store;
    }

    public function agent(Agent $agent): static
    {
        $this->agent = $agent;

        return $this;
    }

    public function provider(AiProvider $provider): static
    {
        $this->provider = $provider;

        return $this;
    }

    /**
     * @return list<Message>
     */
    public function history(): array
    {
        return array_map(
            static fn (array $data): Message => Message::fromArray($data),
            $this->store->messages($this->id),
        );
    }

    /**
     * Send a user message and return the agent result. Tool call/result
     * messages from the run are persisted too.
     */
    public function send(string $input): AgentResult
    {
        $history = $this->history();
        $this->store->append($this->id, Message::user($input)->toArray());

        if ($this->agent === null) {
            throw new \Exora\Ai\AiException('Conversation has no agent attached.');
        }

        $agent = clone $this->agent;

        if ($this->provider !== null) {
            $agent->provider($this->provider);
        }

        try {
            $result = $agent->run($input, $history);
        } catch (\Exora\Ai\AgentStoppedException $e) {
            foreach (array_slice($e->messages, count($history) + 1) as $message) {
                $this->store->append($this->id, $message->toArray());
            }

            $this->store->append($this->id, Message::assistant($e->getMessage())->toArray());

            throw $e;
        }

        $result->conversationId = $this->id;

        // The result starts with the history and the user message, stored already.
        foreach (array_slice($result->messages, count($history) + 1) as $message) {
            $this->store->append($this->id, $message->toArray());
        }

        return $result;
    }

    public function forget(): void
    {
        $this->store->delete($this->id);
    }
}
