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
 * Anthropic (Claude) Messages API driver.
 */
class AnthropicProvider implements AiProvider
{
    public const DEFAULT_MODEL = 'claude-sonnet-5-5';

    public function __construct(
        protected HttpClient $http,
        protected string $apiKey,
        protected string $model = self::DEFAULT_MODEL,
        protected string $baseUrl = 'https://api.anthropic.com',
        protected string $anthropicVersion = '2023-06-01',
        // Some compatible services want "Authorization: Bearer" instead of "x-api-key".
        protected bool $bearer = false,
    ) {
    }

    public function generate(AiRequest $request): AiResponse
    {
        $payload = $this->buildPayload($request);
        $data = $this->http->postJson(
            $this->endpoint('/v1/messages'),
            $payload,
            $this->headers(),
            (int) ($request->options['http_timeout'] ?? 60),
        );
        $response = $this->parseResponse($data);

        return $request->responseSchema === null ? $response : $this->structured($response);
    }

    public function stream(AiRequest $request): iterable
    {
        $payload = $this->buildPayload($request);
        $payload['stream'] = true;

        $content = '';
        $toolCalls = [];
        $finishReason = null;
        $usage = [];

        foreach ($this->http->postJsonStream($this->endpoint('/v1/messages'), $payload, $this->headers()) as $event) {
            $type = (string) ($event['type'] ?? '');

            if ($type === 'error') {
                throw new ProviderException('The provider stopped the answer: ' . (string) ($event['error']['message'] ?? 'unknown error'));
            }

            if ($type === 'content_block_start') {
                $block = $event['content_block'] ?? [];

                if (($block['type'] ?? '') === 'tool_use') {
                    $index = (int) ($event['index'] ?? 0);
                    $toolCalls[$index] = [
                        'id' => (string) ($block['id'] ?? ''),
                        'name' => (string) ($block['name'] ?? ''),
                        'json' => '',
                    ];
                }
            } elseif ($type === 'content_block_delta') {
                $delta = $event['delta'] ?? [];
                $deltaType = (string) ($delta['type'] ?? '');

                if ($deltaType === 'text_delta') {
                    $text = (string) ($delta['text'] ?? '');
                    $content .= $text;

                    if ($text !== '') {
                        yield AiChunk::text($text);
                    }
                } elseif ($deltaType === 'input_json_delta') {
                    $index = (int) ($event['index'] ?? 0);

                    if (isset($toolCalls[$index])) {
                        $toolCalls[$index]['json'] .= (string) ($delta['partial_json'] ?? '');
                    }
                }
            } elseif ($type === 'message_delta') {
                $finishReason = isset($event['delta']['stop_reason']) ? (string) $event['delta']['stop_reason'] : $finishReason;

                if (isset($event['usage'])) {
                    $usage = array_merge($usage, (array) $event['usage']);
                }
            } elseif ($type === 'message_start') {
                if (isset($event['message']['usage'])) {
                    $usage = array_merge($usage, (array) $event['message']['usage']);
                }
            }
        }

        foreach ($toolCalls as $call) {
            $arguments = json_decode($call['json'], true);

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
        $payload = [
            'model' => $request->model ?? $this->model,
            'max_tokens' => (int) ($request->options['max_tokens'] ?? 1024),
            'messages' => $this->formatMessages($request->messages),
        ];

        if ($request->system !== '') {
            $payload['system'] = $request->system;
        }

        if ($request->tools !== []) {
            $payload['tools'] = array_map(fn (array $tool): array => [
                'name' => $tool['name'],
                'description' => $tool['description'] ?? '',
                'input_schema' => $tool['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass()],
            ], $request->tools);
        }

        if ($request->responseSchema !== null) {
            $payload['tools'][] = [
                'name' => 'structured_output',
                'description' => 'Return the final answer using this JSON schema.',
                'input_schema' => $request->responseSchema,
            ];
            // Current models refuse a forced tool_choice, so ask instead.
            $payload['system'] = trim($request->system . "\n\nGive the answer by calling the structured_output tool.");
        }

        if (isset($request->options['temperature'])) {
            $payload['temperature'] = (float) $request->options['temperature'];
        }

        if (isset($request->options['stop_sequences'])) {
            $payload['stop_sequences'] = (array) $request->options['stop_sequences'];
        }

        return $payload;
    }

    /**
     * @param list<Message> $messages
     * @return list<array<string, mixed>>
     */
    protected function formatMessages(array $messages): array
    {
        $formatted = [];
        $pendingToolResults = [];

        $flushToolResults = static function () use (&$formatted, &$pendingToolResults): void {
            if (count($pendingToolResults) > 0) {
                $formatted[] = ['role' => 'user', 'content' => $pendingToolResults];
                $pendingToolResults = [];
            }
        };

        foreach ($messages as $message) {
            if ($message->role === Message::ROLE_SYSTEM) {
                continue;
            }

            if ($message->role === Message::ROLE_TOOL) {
                $pendingToolResults[] = [
                    'type' => 'tool_result',
                    'tool_use_id' => $message->toolCallId ?? '',
                    'content' => $message->content,
                    'is_error' => $message->isError,
                ];

                continue;
            }

            $flushToolResults();

            if ($message->role === Message::ROLE_ASSISTANT && $message->blocks !== []) {
                $formatted[] = ['role' => 'assistant', 'content' => array_map($this->replayed(...), $message->blocks)];
                continue;
            }

            if ($message->role === Message::ROLE_ASSISTANT) {
                $content = [];

                if ($message->content !== '') {
                    $content[] = ['type' => 'text', 'text' => $message->content];
                }

                foreach ($message->toolCalls as $call) {
                    $content[] = [
                        'type' => 'tool_use',
                        'id' => $call->id,
                        'name' => $call->name,
                        'input' => $call->arguments === [] ? new \stdClass() : $call->arguments,
                    ];
                }

                $formatted[] = ['role' => 'assistant', 'content' => $content];
                continue;
            }

            $formatted[] = ['role' => 'user', 'content' => $message->content];
        }

        $flushToolResults();

        return $formatted;
    }

    /**
     * @param array<string, mixed> $block
     *
     * @return array<string, mixed>
     */
    protected function replayed(array $block): array
    {
        // Decoding turned an empty object into an empty array.
        if (($block['type'] ?? '') === 'tool_use' && ($block['input'] ?? null) === []) {
            $block['input'] = new \stdClass();
        }

        return $block;
    }

    /**
     * The structured answer arrives as a tool call; hand it over as text.
     */
    protected function structured(AiResponse $response): AiResponse
    {
        foreach ($response->toolCalls as $call) {
            if ($call->name === 'structured_output') {
                return new AiResponse(
                    (string) json_encode($call->arguments === [] ? new \stdClass() : $call->arguments),
                    [],
                    'stop',
                    $response->usage,
                    $response->model,
                    $response->id,
                    $response->raw,
                );
            }
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function parseResponse(array $data): AiResponse
    {
        $content = '';
        $toolCalls = [];

        foreach ((array) ($data['content'] ?? []) as $block) {
            if (!is_array($block)) {
                continue;
            }

            if (($block['type'] ?? '') === 'text') {
                $content .= (string) ($block['text'] ?? '');
            } elseif (($block['type'] ?? '') === 'tool_use') {
                $toolCalls[] = new ToolCall(
                    (string) ($block['id'] ?? ''),
                    (string) ($block['name'] ?? ''),
                    is_array($block['input'] ?? null) ? $block['input'] : [],
                );
            }
        }

        $usage = [];

        if (isset($data['usage']) && is_array($data['usage'])) {
            $usage = [
                'input_tokens' => (int) ($data['usage']['input_tokens'] ?? 0),
                'output_tokens' => (int) ($data['usage']['output_tokens'] ?? 0),
            ];
        }

        return new AiResponse(
            $content,
            $toolCalls,
            $this->normalizeFinishReason(isset($data['stop_reason']) ? (string) $data['stop_reason'] : 'end_turn'),
            $usage,
            isset($data['model']) ? (string) $data['model'] : null,
            isset($data['id']) ? (string) $data['id'] : null,
            $data,
        );
    }

    protected function normalizeFinishReason(?string $reason): string
    {
        return match ($reason) {
            'tool_use' => 'tool_calls',
            'end_turn', 'stop_sequence' => 'stop',
            'max_tokens' => 'length',
            default => $reason ?? 'stop',
        };
    }

    /**
     * @return array<string, string>
     */
    protected function headers(): array
    {
        return ($this->bearer ? ['Authorization' => 'Bearer ' . $this->apiKey] : ['x-api-key' => $this->apiKey])
            + ['anthropic-version' => $this->anthropicVersion];
    }

    protected function endpoint(string $path): string
    {
        return rtrim($this->baseUrl, '/') . $path;
    }
}
