<?php

declare(strict_types=1);

namespace Exora\Ai;

use Exora\Ai\Contracts\AiProvider;
use Exora\Ai\Tool\Tool;

/**
 * Base class for AI agents: instructions, model, tools, and guard rails
 * (max steps, token budget, timeout).
 *
 *   class SupportAgent extends Agent {
 *       public function instructions(): string { return 'Bantu pelanggan...'; }
 *       public function tools(): array { return [new CheckOrderStatus()]; }
 *   }
 *   $reply = SupportAgent::make()->prompt('Di mana pesanan saya?');
 */
/**
 * @phpstan-consistent-constructor
 */
abstract class Agent
{
    protected ?AiProvider $provider = null;

    protected ?string $model = null;

    protected int $maxSteps = 8;

    protected ?int $maxTokens = null;

    protected int $timeout = 60;

    /** @var (callable(Tool, array<string, mixed>): bool)|null */
    protected $confirmToolCallback = null;

    /** @var (callable(array<string, mixed>, Agent): void)|null */
    protected $onStepCallback = null;

    /** @var array<string, mixed> */
    protected array $options = [];

    public function instructions(): string
    {
        return '';
    }

    /**
     * @return list<Tool>
     */
    public function tools(): array
    {
        return [];
    }

    public static function make(): static
    {
        return new static();
    }

    public function provider(AiProvider $provider): static
    {
        $this->provider = $provider;

        return $this;
    }

    public function model(?string $model): static
    {
        $this->model = $model;

        return $this;
    }

    public function maxSteps(int $steps): static
    {
        $this->maxSteps = max(1, $steps);

        return $this;
    }

    public function maxTokens(?int $tokens): static
    {
        $this->maxTokens = $tokens;

        return $this;
    }

    public function timeout(int $seconds): static
    {
        $this->timeout = max(1, $seconds);

        return $this;
    }

    /**
     * @param array<string, mixed> $options temperature, max_tokens, ...
     */
    public function withOptions(array $options): static
    {
        $this->options = array_merge($this->options, $options);

        return $this;
    }

    /**
     * Confirmation hook for tools that change data.
     *
     * @param callable(Tool, array<string, mixed>): bool $callback
     */
    public function confirmToolsWith(callable $callback): static
    {
        $this->confirmToolCallback = $callback;

        return $this;
    }

    /**
     * Called before each model request (for logging / tracing).
     *
     * @param callable(array<string, mixed>, Agent): void $callback
     */
    public function onStep(callable $callback): static
    {
        $this->onStepCallback = $callback;

        return $this;
    }

    /**
     * Run the agent with a user message and return the final text.
     *
     * @param list<Message> $history previous conversation messages
     */
    public function prompt(string $input, array $history = []): string
    {
        return $this->run($input, $history)->text;
    }

    /**
     * Run the agent, handling tool calls in a loop until a final answer.
     *
     * @param list<Message> $history
     */
    public function run(string $input, array $history = []): AgentResult
    {
        $provider = $this->resolveProvider();
        $tools = $this->toolMap();
        $messages = [...$history, Message::user($input)];
        $executed = [];
        $usage = ['input_tokens' => 0, 'output_tokens' => 0];
        $startedAt = microtime(true);
        $finalText = '';
        $finishReason = 'stop';
        $steps = 0;

        try {
            for ($step = 1; $step <= $this->maxSteps; $step++) {
                if ($this->maxTokens !== null && ($usage['input_tokens'] + $usage['output_tokens']) >= $this->maxTokens) {
                    throw new AiException('Agent stopped: token budget exceeded.');
                }

                if ((microtime(true) - $startedAt) > $this->timeout) {
                    throw new AiException('Agent stopped: timeout exceeded.');
                }

                $request = new AiRequest(
                    messages: $messages,
                    model: $this->model,
                    system: $this->systemPrompt($tools),
                    tools: array_values(array_map(static fn (Tool $tool): array => $tool->toDefinition(), $tools)),
                    options: array_merge(
                        ['max_tokens' => 1024],
                        $this->options,
                        // One request may not outlast what is left of the run.
                        ['http_timeout' => max(1, min((int) ($this->options['http_timeout'] ?? 60), (int) ceil($this->timeout - (microtime(true) - $startedAt))))],
                    ),
                );

                if ($this->onStepCallback !== null) {
                    ($this->onStepCallback)(['step' => $step, 'messages' => count($messages)], $this);
                }

                $response = $provider->generate($request);
                $steps = $step;

                $usage['input_tokens'] += $response->inputTokens();
                $usage['output_tokens'] += $response->outputTokens();
                $finishReason = $response->finishReason;

                if (!$response->hasToolCalls()) {
                    $finalText = $response->content;
                    $messages[] = Message::assistant($response->content);
                    break;
                }

                // Thinking blocks must go back exactly as they came.
                $blocks = is_array($response->raw['content'] ?? null) ? array_values($response->raw['content']) : [];
                $messages[] = Message::assistant($response->content, $response->toolCalls, $blocks);

                foreach ($response->toolCalls as $toolCall) {
                    $result = $this->executeTool($toolCall, $tools, $executed);
                    $messages[] = Message::toolResult($toolCall->id, $result['content'], $toolCall->name, $result['error'] !== null);
                }

                if ($step === $this->maxSteps) {
                    throw new AiException("Agent stopped: maximum steps ({$this->maxSteps}) reached.");
                }
            }
        } catch (\Throwable $e) {
            if ($executed === []) {
                throw $e;
            }

            throw new AgentStoppedException($e->getMessage(), array_values($messages), $e);
        }

        return new AgentResult($finalText, $messages, $executed, $usage, $finishReason, $steps);
    }

    /**
     * Stream the agent run as SSE-formatted text chunks ("data: ...\n\n").
     * For tool-using agents the non-streaming loop runs first and the final
     * answer is streamed as a single event when tools are involved; when no
     * tools are called the provider stream is forwarded incrementally.
     *
     * @param list<Message> $history
     * @return iterable<string>
     */
    public function stream(string $input, array $history = []): iterable
    {
        $provider = $this->resolveProvider();
        $tools = $this->toolMap();

        if ($tools === []) {
            $request = new AiRequest(
                messages: [...$history, Message::user($input)],
                model: $this->model,
                system: $this->instructions(),
                options: array_merge(['max_tokens' => 1024], $this->options),
            );

            foreach ($provider->stream($request) as $chunk) {
                if ($chunk->isText()) {
                    yield 'data: ' . json_encode(['type' => 'text', 'text' => $chunk->text], JSON_THROW_ON_ERROR) . "\n\n";
                } elseif ($chunk->isDone()) {
                    yield 'data: ' . json_encode(['type' => 'done', 'finish_reason' => $chunk->finishReason], JSON_THROW_ON_ERROR) . "\n\n";
                }
            }

            yield "data: [DONE]\n\n";

            return;
        }

        $result = $this->run($input, $history);

        yield 'data: ' . json_encode(['type' => 'text', 'text' => $result->text], JSON_THROW_ON_ERROR) . "\n\n";
        yield 'data: ' . json_encode(['type' => 'done', 'finish_reason' => $result->finishReason, 'usage' => $result->usage], JSON_THROW_ON_ERROR) . "\n\n";
        yield "data: [DONE]\n\n";
    }

    /**
     * @param array<string, Tool> $tools
     */
    protected function systemPrompt(array $tools): string
    {
        $prompt = $this->instructions();

        if ($tools !== []) {
            $prompt .= ($prompt !== '' ? "\n\n" : '')
                . 'Gunakan tools yang tersedia bila perlu. Jangan mengarang data. '
                . 'Argumen tool harus sesuai schema; aksi yang mengubah data butuh konfirmasi pengguna.';
        }

        return $prompt;
    }

    /**
     * @return array<string, Tool>
     */
    protected function toolMap(): array
    {
        $map = [];

        foreach ($this->tools() as $tool) {
            $map[$tool->name()] = $tool;
        }

        return $map;
    }

    /**
     * @param array<string, Tool> $tools
     * @param list<array{name: string, arguments: array<string, mixed>, result: mixed, error: ?string}> $executed
     * @return array{content: string, error: ?string}
     */
    protected function executeTool(ToolCall $call, array $tools, array &$executed): array
    {
        if (!isset($tools[$call->name])) {
            $error = "Tool [{$call->name}] is not available.";
            $executed[] = ['name' => $call->name, 'arguments' => $call->arguments, 'result' => null, 'error' => $error];

            return ['content' => $error, 'error' => $error];
        }

        $tool = $tools[$call->name];

        $validationError = $tool->validateArguments($call->arguments);

        if ($validationError !== null) {
            $executed[] = ['name' => $call->name, 'arguments' => $call->arguments, 'result' => null, 'error' => $validationError];

            return ['content' => $validationError, 'error' => $validationError];
        }

        if ($tool->requiresConfirmation()) {
            if ($this->confirmToolCallback === null) {
                $error = "Tool [{$call->name}] needs user confirmation, and none is configured.";
                $executed[] = ['name' => $call->name, 'arguments' => $call->arguments, 'result' => null, 'error' => $error];

                return ['content' => $error, 'error' => $error];
            }

            $approved = ($this->confirmToolCallback)($tool, $call->arguments);

            if ($approved !== true) {
                $error = "User declined to run tool [{$call->name}].";
                $executed[] = ['name' => $call->name, 'arguments' => $call->arguments, 'result' => null, 'error' => $error];

                return ['content' => $error, 'error' => $error];
            }
        }

        try {
            $result = $tool->execute($call->arguments);
            // It ran: what cannot be encoded is replaced, never called a failure.
            $content = is_string($result) ? $result : (string) json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            $executed[] = ['name' => $call->name, 'arguments' => $call->arguments, 'result' => $result, 'error' => null];

            return ['content' => $content, 'error' => null];
        } catch (\Throwable $e) {
            // Exception details stay on the server; the model only learns that it failed.
            $this->logToolFailure($call->name, $e);
            $error = "Tool [{$call->name}] failed.";
            $executed[] = ['name' => $call->name, 'arguments' => $call->arguments, 'result' => null, 'error' => $error];

            return ['content' => $error, 'error' => $error];
        }
    }

    protected function logToolFailure(string $tool, \Throwable $e): void
    {
        $message = "Tool [{$tool}] failed: " . $e->getMessage();
        $app = \Exora\Core\Application::getInstance();
        $manager = $app !== null && $app->has('log') ? $app->make('log') : null;

        if ($manager instanceof \Exora\Core\Log\LogManager) {
            $manager->channel()->error($message, ['exception' => $e]);

            return;
        }

        error_log($message);
    }

    protected function resolveProvider(): AiProvider
    {
        if ($this->provider !== null) {
            return $this->provider;
        }

        $app = \Exora\Core\Application::getInstance();

        if ($app !== null && $app->has(\Exora\Ai\AiManager::class)) {
            $manager = $app->make(\Exora\Ai\AiManager::class);

            if ($manager instanceof \Exora\Ai\AiManager) {
                return $manager->provider();
            }
        }

        throw new AiException('No AI provider configured. Call provider() on the agent or register AiServiceProvider.');
    }
}
