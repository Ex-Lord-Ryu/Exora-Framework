<?php

declare(strict_types=1);

namespace Exora\Ai\Provider;

use Exora\Ai\AiChunk;
use Exora\Ai\AiRequest;
use Exora\Ai\AiResponse;
use Exora\Ai\Contracts\AiProvider;
use Exora\Ai\Http\HttpClient;
use Exora\Ai\Message;
use Exora\Ai\ProviderException;
use Exora\Ai\ToolCall;

/**
 * OpenAI-compatible Chat Completions driver (OpenAI, Groq, OpenRouter, local
 * servers exposing /v1/chat/completions, ...).
 */
class OpenAiCompatibleProvider implements AiProvider
{
    public const DEFAULT_MODEL = 'gpt-4o-mini';

    public function __construct(
        protected HttpClient $http,
        protected string $apiKey,
        protected string $model = self::DEFAULT_MODEL,
        protected string $baseUrl = 'https://api.openai.com/v1',
    ) {
    }

    public function generate(AiRequest $request): AiResponse
    {
        $payload = $this->buildPayload($request);
        $data = $this->http->postJson($this->endpoint('/chat/completions'), $payload, $this->headers(), (int) ($request->options['http_timeout'] ?? 60));

        return $this->parseResponse($data);
    }

    public function stream(AiRequest $request): iterable
    {
        $payload = $this->buildPayload($request);
        $payload['stream'] = true;
        $payload['stream_options'] = ['include_usage' => true];

        $toolCalls = [];
        $finishReason = null;
        $usage = [];

        foreach ($this->http->postJsonStream($this->endpoint('/chat/completions'), $payload, $this->headers()) as $event) {
            if (isset($event['error'])) {
                $message = is_array($event['error']) ? (string) ($event['error']['message'] ?? 'unknown error') : (string) $event['error'];

                throw new ProviderException('The provider stopped the answer: ' . $message);
            }

            if (isset($event['usage']) && is_array($event['usage'])) {
                $usage = [
                    'input_tokens' => (int) ($event['usage']['prompt_tokens'] ?? 0),
                    'output_tokens' => (int) ($event['usage']['completion_tokens'] ?? 0),
                ];
            }

            $choices = $event['choices'] ?? [];

            if (!is_array($choices) || $choices === []) {
                continue;
            }

            $choice = $choices[0] ?? [];
            $delta = $choice['delta'] ?? [];

            if (isset($delta['content']) && is_string($delta['content']) && $delta['content'] !== '') {
                yield AiChunk::text($delta['content']);
            }

            foreach ((array) ($delta['tool_calls'] ?? []) as $toolDelta) {
                if (!is_array($toolDelta)) {
                    continue;
                }

                $index = (int) ($toolDelta['index'] ?? 0);
                $toolCalls[$index] ??= ['id' => '', 'name' => '', 'arguments' => ''];
                $toolCalls[$index]['id'] = (string) ($toolDelta['id'] ?? $toolCalls[$index]['id']);
                $toolCalls[$index]['name'] = (string) ($toolDelta['function']['name'] ?? $toolCalls[$index]['name']);
                $toolCalls[$index]['arguments'] .= (string) ($toolDelta['function']['arguments'] ?? '');
            }

            if (isset($choice['finish_reason'])) {
                $finishReason = (string) $choice['finish_reason'];
            }
        }

        foreach ($toolCalls as $call) {
            $arguments = json_decode($call['arguments'], true);

            yield AiChunk::toolCall(new ToolCall(
                $call['id'],
                $call['name'],
                is_array($arguments) ? $arguments : [],
            ));
        }

        if ($usage !== []) {
            yield AiChunk::usage($usage, $this->normalizeFinishReason($finishReason));
        }

        yield AiChunk::done($this->normalizeFinishReason($finishReason));
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildPayload(AiRequest $request): array
    {
        $messages = [];

        if ($request->system !== '') {
            $messages[] = ['role' => 'system', 'content' => $request->system];
        }

        foreach ($request->messages as $message) {
            if ($message->role === Message::ROLE_SYSTEM) {
                $messages[] = ['role' => 'system', 'content' => $message->content];
                continue;
            }

            if ($message->role === Message::ROLE_TOOL) {
                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $message->toolCallId ?? '',
                    'content' => $message->content,
                ];
                continue;
            }

            if ($message->role === Message::ROLE_ASSISTANT) {
                $entry = ['role' => 'assistant', 'content' => $message->content !== '' ? $message->content : null];

                if ($message->toolCalls !== []) {
                    $entry['tool_calls'] = array_map(static fn (ToolCall $call): array => [
                        'id' => $call->id,
                        'type' => 'function',
                        'function' => [
                            'name' => $call->name,
                            'arguments' => json_encode($call->arguments === [] ? new \stdClass() : $call->arguments, JSON_THROW_ON_ERROR),
                        ],
                    ], $message->toolCalls);
                }

                $messages[] = $entry;
                continue;
            }

            $messages[] = ['role' => 'user', 'content' => $message->content];
        }

        $payload = [
            'model' => $request->model ?? $this->model,
            'messages' => $messages,
        ];

        if (isset($request->options['max_tokens'])) {
            $payload['max_tokens'] = (int) $request->options['max_tokens'];
        }

        if (isset($request->options['temperature'])) {
            $payload['temperature'] = (float) $request->options['temperature'];
        }

        if ($request->tools !== []) {
            $payload['tools'] = array_map(static fn (array $tool): array => [
                'type' => 'function',
                'function' => [
                    'name' => $tool['name'],
                    'description' => $tool['description'] ?? '',
                    'parameters' => $tool['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass()],
                ],
            ], $request->tools);
        }

        if ($request->responseSchema !== null) {
            $payload['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'structured_output',
                    'schema' => $request->responseSchema,
                    'strict' => true,
                ],
            ];
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function parseResponse(array $data): AiResponse
    {
        $choice = $data['choices'][0] ?? [];
        $message = $choice['message'] ?? [];
        $content = is_string($message['content'] ?? null) ? $message['content'] : '';
        $toolCalls = [];

        foreach ((array) ($message['tool_calls'] ?? []) as $call) {
            if (!is_array($call)) {
                continue;
            }

            $arguments = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);

            $toolCalls[] = new ToolCall(
                (string) ($call['id'] ?? ''),
                (string) ($call['function']['name'] ?? ''),
                is_array($arguments) ? $arguments : [],
            );
        }

        $usage = [];

        if (isset($data['usage']) && is_array($data['usage'])) {
            $usage = [
                'input_tokens' => (int) ($data['usage']['prompt_tokens'] ?? 0),
                'output_tokens' => (int) ($data['usage']['completion_tokens'] ?? 0),
            ];
        }

        return new AiResponse(
            $content,
            $toolCalls,
            $this->normalizeFinishReason(isset($choice['finish_reason']) ? (string) $choice['finish_reason'] : 'stop'),
            $usage,
            isset($data['model']) ? (string) $data['model'] : null,
            isset($data['id']) ? (string) $data['id'] : null,
            $data,
        );
    }

    protected function normalizeFinishReason(?string $reason): string
    {
        return match ($reason) {
            'tool_calls', 'function_call' => 'tool_calls',
            'stop' => 'stop',
            'length' => 'length',
            default => $reason ?? 'stop',
        };
    }

    /**
     * @return array<string, string>
     */
    protected function headers(): array
    {
        return ['Authorization' => 'Bearer ' . $this->apiKey];
    }

    protected function endpoint(string $path): string
    {
        return rtrim($this->baseUrl, '/') . $path;
    }
}
