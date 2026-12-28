<?php

declare(strict_types=1);

use Exora\Ai\AiManager;
use Exora\Ai\Conversation\ArrayConversationStore;
use Exora\Ai\Conversation\Conversation;
use Exora\Ai\Conversation\ConversationStore;
use Exora\Ai\Structured\StructuredOutput;
use Exora\Core\Application;

if (!function_exists('ai')) {
    /**
     * Get the AI manager or a provider by name.
     */
    function ai(?string $provider = null): mixed
    {
        $app = Application::getInstance();

        if ($app === null || !$app->has(AiManager::class)) {
            throw new RuntimeException('AI is not available. Register AiServiceProvider.');
        }

        $manager = $app->make(AiManager::class);

        if (!$manager instanceof AiManager) {
            throw new RuntimeException('AI is not available.');
        }

        return $provider === null ? $manager : $manager->provider($provider);
    }
}

if (!function_exists('ai_conversation')) {
    /**
     * Start or resume a conversation by id.
     */
    function ai_conversation(string $id, ?Exora\Ai\Agent $agent = null): Conversation
    {
        $app = Application::getInstance();

        if ($app !== null && $app->has(ConversationStore::class)) {
            $resolved = $app->make(ConversationStore::class);

            if ($resolved instanceof ConversationStore) {
                return new Conversation($resolved, $id, $agent);
            }
        }

        // In a web request the history would be gone with the response.
        if ($app !== null && !$app->runningInConsole()) {
            logger()->warning('ai_conversation() keeps the history in memory only. Set "conversations" => "database" in config/ai.php.');
        }

        return new Conversation(new ArrayConversationStore(), $id, $agent);
    }
}

if (!function_exists('ai_structured')) {
    /**
     * Generate structured JSON output validated against a schema.
     *
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    function ai_structured(string $prompt, array $schema, ?string $system = null, array $options = [], ?Exora\Ai\Contracts\AiProvider $provider = null): array
    {
        $provider ??= ai()->provider();

        return (new StructuredOutput($provider))->generate($prompt, $schema, $system, $options);
    }
}
