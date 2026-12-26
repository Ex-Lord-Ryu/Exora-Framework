<?php

declare(strict_types=1);

namespace Exora\Tests\Ai;

use Exora\Ai\AiChunk;
use Exora\Ai\AiRequest;
use Exora\Ai\Contracts\AiProvider;
use Exora\Ai\Http\HttpClient;
use Exora\Ai\Message;
use Exora\Ai\Provider\AnthropicProvider;
use Exora\Ai\Provider\FakeProvider;
use Exora\Ai\Provider\OpenAiCompatibleProvider;
use Exora\Ai\Structured\StructuredOutput;
use Exora\Ai\ToolCall;
use PHPUnit\Framework\TestCase;

class RecordingHttpClient implements HttpClient
{
    /** @var list<array{url: string, payload: array<string, mixed>, headers: array<string, string>}> */
    public array $requests = [];

    /** @var array<string, mixed> */
    public array $jsonResponse = [];

    /** @var list<array<string, mixed>> */
    public array $streamEvents = [];

    public function postJson(string $url, array $payload, array $headers = [], int $timeout = 60): array
    {
        $this->requests[] = ['url' => $url, 'payload' => $payload, 'headers' => $headers];

        return $this->jsonResponse;
    }

    public function postJsonStream(string $url, array $payload, array $headers = [], int $timeout = 120): iterable
    {
        $this->requests[] = ['url' => $url, 'payload' => $payload, 'headers' => $headers];

        foreach ($this->streamEvents as $event) {
            yield $event;
        }
    }
}

class ProviderTest extends TestCase
{
    public function test_anthropic_generate_builds_payload_and_parses_text_and_tool_calls(): void
    {
        $http = new RecordingHttpClient();
        $http->jsonResponse = [
            'id' => 'msg_1',
            'model' => 'claude-sonnet-5-5',
            'content' => [
                ['type' => 'text', 'text' => 'Let me check that.'],
                ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'check_order', 'input' => ['order_id' => 42]],
            ],
            'stop_reason' => 'tool_use',
            'usage' => ['input_tokens' => 12, 'output_tokens' => 7],
        ];

        $provider = new AnthropicProvider($http, 'sk-ant-test', 'claude-sonnet-5-5');
        $response = $provider->generate(new AiRequest(
            messages: [Message::user('Where is my order?')],
            system: 'Be helpful.',
            tools: [['name' => 'check_order', 'description' => 'Check order', 'parameters' => ['type' => 'object', 'properties' => ['order_id' => ['type' => 'integer']], 'required' => ['order_id']]]],
        ));

        $this->assertCount(1, $http->requests);
        $request = $http->requests[0];
        $this->assertSame('https://api.anthropic.com/v1/messages', $request['url']);
        $this->assertSame('sk-ant-test', $request['headers']['x-api-key']);
        $this->assertSame('2023-06-01', $request['headers']['anthropic-version']);
        $this->assertSame('claude-sonnet-5-5', $request['payload']['model']);
        $this->assertSame('Be helpful.', $request['payload']['system']);
        $this->assertSame([['role' => 'user', 'content' => 'Where is my order?']], $request['payload']['messages']);
        $this->assertSame('check_order', $request['payload']['tools'][0]['name']);

        $this->assertSame('Let me check that.', $response->content);
        $this->assertTrue($response->hasToolCalls());
        $this->assertSame('toolu_1', $response->toolCalls[0]->id);
        $this->assertSame('check_order', $response->toolCalls[0]->name);
        $this->assertSame(['order_id' => 42], $response->toolCalls[0]->arguments);
        $this->assertSame('tool_calls', $response->finishReason);
        $this->assertSame(12, $response->inputTokens());
        $this->assertSame(7, $response->outputTokens());
    }

    public function test_a_compatible_service_gets_its_own_address_and_key_header(): void
    {
        $manager = new \Exora\Ai\AiManager(new \Exora\Core\Container\Container(), ['providers' => [
            'proxy' => ['driver' => 'anthropic', 'api_key' => 'k', 'base_url' => 'https://proxy.test/anthropic', 'auth' => 'bearer'],
            'empty' => ['driver' => 'anthropic', 'api_key' => 'k', 'base_url' => ''],
        ]]);
        $address = static fn (string $name): string => (string) (new \ReflectionMethod(AnthropicProvider::class, 'endpoint'))->invoke($manager->provider($name), '/v1/messages');
        $headers = static fn (string $name): array => (array) (new \ReflectionMethod(AnthropicProvider::class, 'headers'))->invoke($manager->provider($name));

        $this->assertSame('https://proxy.test/anthropic/v1/messages', $address('proxy'));
        $this->assertSame('Bearer k', $headers('proxy')['Authorization']);
        $this->assertArrayNotHasKey('x-api-key', $headers('proxy'));
        $this->assertSame('https://api.anthropic.com/v1/messages', $address('empty'));
        $this->assertSame('k', $headers('empty')['x-api-key']);
    }

    public function test_anthropic_formats_tool_results_and_assistant_tool_use(): void
    {
        $http = new RecordingHttpClient();
        $http->jsonResponse = ['content' => [['type' => 'text', 'text' => 'Your order is shipped.']], 'stop_reason' => 'end_turn'];

        $provider = new AnthropicProvider($http, 'key');
        $provider->generate(new AiRequest(
            messages: [
                Message::user('Where is my order?'),
                Message::assistant('', [new ToolCall('toolu_1', 'check_order', ['order_id' => 42])]),
                Message::toolResult('toolu_1', '{"status":"shipped"}', 'check_order'),
            ],
        ));

        $messages = $http->requests[0]['payload']['messages'];

        $this->assertSame('user', $messages[0]['role']);
        $this->assertSame('assistant', $messages[1]['role']);
        $this->assertSame('tool_use', $messages[1]['content'][0]['type']);
        $this->assertSame('user', $messages[2]['role']);
        $this->assertSame('tool_result', $messages[2]['content'][0]['type']);
        $this->assertSame('toolu_1', $messages[2]['content'][0]['tool_use_id']);
    }

    public function test_thinking_blocks_go_back_with_the_tool_results(): void
    {
        $blocks = [
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'],
            ['type' => 'tool_use', 'id' => 't1', 'name' => 'look', 'input' => []],
        ];
        $provider = new class (new RecordingHttpClient()) extends AnthropicProvider {
            public function __construct(RecordingHttpClient $http)
            {
                parent::__construct($http, 'key');
            }

            /**
             * @param list<Message> $messages
             *
             * @return array<mixed>
             */
            public function formatted(array $messages): array
            {
                return $this->formatMessages($messages);
            }
        };

        $sent = $provider->formatted([Message::assistant('', [], $blocks)]);
        $this->assertSame('sig', $sent[0]['content'][0]['signature']);
        $this->assertSame('{}', json_encode($sent[0]['content'][1]['input']));
    }

    public function test_anthropic_structured_output_comes_back_as_text_without_forcing_the_tool(): void
    {
        $http = new RecordingHttpClient();
        $http->jsonResponse = ['content' => [['type' => 'tool_use', 'id' => 't1', 'name' => 'structured_output', 'input' => ['total' => 3]]]];
        $provider = new AnthropicProvider($http, 'key');

        $this->assertSame(['total' => 3], (new StructuredOutput($provider))->generate('count', [
            'type' => 'object',
            'properties' => ['total' => ['type' => 'integer']],
        ]));
        $this->assertArrayNotHasKey('tool_choice', $http->requests[0]['payload']);
    }

    public function test_anthropic_stream_yields_text_tool_and_done_chunks(): void
    {
        $http = new RecordingHttpClient();
        $http->streamEvents = [
            ['type' => 'message_start', 'message' => ['usage' => ['input_tokens' => 20]]],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => 'Hel']],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => 'lo']],
            ['type' => 'content_block_start', 'index' => 1, 'content_block' => ['type' => 'tool_use', 'id' => 'toolu_2', 'name' => 'lookup']],
            ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '{"q":']],
            ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '"x"}']],
            ['type' => 'message_delta', 'delta' => ['stop_reason' => 'tool_use'], 'usage' => ['output_tokens' => 5]],
        ];

        $provider = new AnthropicProvider($http, 'key');
        $chunks = iterator_to_array($provider->stream(new AiRequest(messages: [Message::user('hi')])), false);

        $this->assertTrue($http->requests[0]['payload']['stream']);

        $text = '';
        $toolCalls = [];
        $done = null;

        foreach ($chunks as $chunk) {
            if ($chunk->type === AiChunk::TYPE_TEXT) {
                $text .= $chunk->text;
            } elseif ($chunk->type === AiChunk::TYPE_TOOL_CALL) {
                $toolCalls[] = $chunk->toolCall;
            } elseif ($chunk->type === AiChunk::TYPE_DONE) {
                $done = $chunk;
            }
        }

        $this->assertSame('Hello', $text);
        $this->assertCount(1, $toolCalls);
        $toolCall = $toolCalls[0];
        $this->assertNotNull($toolCall);
        $this->assertSame('lookup', $toolCall->name);
        $this->assertSame(['q' => 'x'], $toolCall->arguments);
        $this->assertNotNull($done);
        $this->assertSame('tool_calls', $done->finishReason);
    }

    public function test_openai_compatible_generate_and_tool_calls(): void
    {
        $http = new RecordingHttpClient();
        $http->jsonResponse = [
            'id' => 'chatcmpl-1',
            'model' => 'gpt-4o-mini',
            'choices' => [[
                'message' => [
                    'role' => 'assistant',
                    'content' => null,
                    'tool_calls' => [[
                        'id' => 'call_1',
                        'type' => 'function',
                        'function' => ['name' => 'get_weather', 'arguments' => '{"city":"Jakarta"}'],
                    ]],
                ],
                'finish_reason' => 'tool_calls',
            ]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 4],
        ];

        $provider = new OpenAiCompatibleProvider($http, 'sk-test', 'gpt-4o-mini');
        $response = $provider->generate(new AiRequest(
            messages: [Message::user('Weather in Jakarta?')],
            system: 'You are a weather bot.',
            tools: [['name' => 'get_weather', 'description' => 'Get weather', 'parameters' => ['type' => 'object', 'properties' => ['city' => ['type' => 'string']]]]],
        ));

        $request = $http->requests[0];
        $this->assertSame('https://api.openai.com/v1/chat/completions', $request['url']);
        $this->assertSame('Bearer sk-test', $request['headers']['Authorization']);
        $this->assertSame('system', $request['payload']['messages'][0]['role']);
        $this->assertSame('function', $request['payload']['tools'][0]['type']);

        $this->assertTrue($response->hasToolCalls());
        $this->assertSame('call_1', $response->toolCalls[0]->id);
        $this->assertSame(['city' => 'Jakarta'], $response->toolCalls[0]->arguments);
        $this->assertSame('tool_calls', $response->finishReason);
    }

    public function test_openai_compatible_stream_aggregates_deltas(): void
    {
        $http = new RecordingHttpClient();
        $http->streamEvents = [
            ['choices' => [['delta' => ['content' => 'Hi '], 'finish_reason' => null]]],
            ['choices' => [['delta' => ['content' => 'there'], 'finish_reason' => null]]],
            ['choices' => [['delta' => ['tool_calls' => [['index' => 0, 'id' => 'call_9', 'function' => ['name' => 'do_thing', 'arguments' => '{"a":']]]], 'finish_reason' => null]]],
            ['choices' => [['delta' => ['tool_calls' => [['index' => 0, 'function' => ['arguments' => '1}']]]], 'finish_reason' => 'tool_calls']]],
            ['choices' => [], 'usage' => ['prompt_tokens' => 3, 'completion_tokens' => 2]],
        ];

        $provider = new OpenAiCompatibleProvider($http, 'key');
        $chunks = iterator_to_array($provider->stream(new AiRequest(messages: [Message::user('hi')])), false);

        $text = '';
        $toolCalls = [];
        $usage = [];

        foreach ($chunks as $chunk) {
            if ($chunk->type === AiChunk::TYPE_TEXT) {
                $text .= $chunk->text;
            } elseif ($chunk->type === AiChunk::TYPE_TOOL_CALL) {
                $toolCalls[] = $chunk->toolCall;
            } elseif ($chunk->type === AiChunk::TYPE_USAGE) {
                $usage = $chunk->usage;
            }
        }

        $this->assertSame('Hi there', $text);
        $this->assertCount(1, $toolCalls);
        $toolCall = $toolCalls[0];
        $this->assertNotNull($toolCall);
        $this->assertSame(['a' => 1], $toolCall->arguments);
        $this->assertSame(['input_tokens' => 3, 'output_tokens' => 2], $usage);
    }

    public function test_fake_provider_scripts_responses_and_streams(): void
    {
        $provider = new FakeProvider();
        $provider->respondWith('Hello world');
        $provider->respondWithToolCalls([new ToolCall('c1', 'lookup', ['q' => 'x'])]);

        $first = $provider->generate(new AiRequest(messages: [Message::user('hi')]));
        $this->assertSame('Hello world', $first->content);
        $this->assertSame('stop', $first->finishReason);

        $chunks = iterator_to_array($provider->stream(new AiRequest(messages: [Message::user('again')])), false);
        $this->assertSame('tool_call', $chunks[0]->type);
        $this->assertSame('lookup', $chunks[0]->toolCall?->name);
        $last = end($chunks);
        $this->assertInstanceOf(AiChunk::class, $last);
        $this->assertTrue($last->isDone());

        $this->assertCount(2, $provider->recorded());
        $this->assertSame('again', $provider->lastRequest()?->messages[0]->content);
    }

    public function test_provider_interface_is_implemented(): void
    {
        $this->assertInstanceOf(AiProvider::class, new FakeProvider());
        $this->assertInstanceOf(AiProvider::class, new AnthropicProvider(new RecordingHttpClient(), 'k'));
        $this->assertInstanceOf(AiProvider::class, new OpenAiCompatibleProvider(new RecordingHttpClient(), 'k'));
    }
}
