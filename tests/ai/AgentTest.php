<?php

declare(strict_types=1);

namespace Exora\Tests\Ai;

use Exora\Ai\Agent;
use Exora\Ai\AiException;
use Exora\Ai\AiResponse;
use Exora\Ai\Conversation\ArrayConversationStore;
use Exora\Ai\Conversation\Conversation;
use Exora\Ai\Conversation\DatabaseConversationStore;
use Exora\Ai\Provider\FakeProvider;
use Exora\Ai\Structured\SchemaValidator;
use Exora\Ai\Structured\StructuredOutput;
use Exora\Ai\Tool\Tool;
use Exora\Ai\ToolCall;
use Exora\Database\DatabaseManager;
use PHPUnit\Framework\TestCase;

class CheckOrderTool extends Tool
{
    /** @var list<array<string, mixed>> */
    public array $calls = [];

    public function name(): string
    {
        return 'check_order_status';
    }

    public function description(): string
    {
        return 'Check the status of an order by id';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => ['order_id' => ['type' => 'integer']],
            'required' => ['order_id'],
        ];
    }

    public function handle(array $arguments): mixed
    {
        $this->calls[] = $arguments;

        return ['order_id' => $arguments['order_id'], 'status' => 'shipped'];
    }
}

class DeleteAccountTool extends Tool
{
    public int $runs = 0;

    public function name(): string
    {
        return 'delete_account';
    }

    public function description(): string
    {
        return 'Delete an account';
    }

    public function parameters(): array
    {
        return ['type' => 'object', 'properties' => ['user_id' => ['type' => 'integer']], 'required' => ['user_id']];
    }

    public function requiresConfirmation(): bool
    {
        return true;
    }

    public function handle(array $arguments): mixed
    {
        $this->runs++;

        return ['deleted' => $arguments['user_id']];
    }
}

class SupportAgent extends Agent
{
    public function __construct(public CheckOrderTool $orderTool = new CheckOrderTool())
    {
    }

    public function instructions(): string
    {
        return 'Bantu pelanggan dengan singkat dan jelas.';
    }

    public function tools(): array
    {
        return [$this->orderTool];
    }
}

class AgentTest extends TestCase
{
    public function test_agent_without_tools_returns_text(): void
    {
        $provider = (new FakeProvider())->respondWith('Halo! Ada yang bisa dibantu?');
        $agent = (new SupportAgent())->provider($provider);

        // Tools defined, but model answers directly.
        $result = $agent->run('Halo');

        $this->assertSame('Halo! Ada yang bisa dibantu?', $result->text);
        $this->assertSame(1, $result->steps);
        $this->assertSame([], $result->toolCalls);
    }

    public function test_agent_executes_tool_call_and_loops_to_final_answer(): void
    {
        $provider = new FakeProvider();
        $provider->respondWithToolCalls([new ToolCall('call_1', 'check_order_status', ['order_id' => 42])]);
        $provider->respondWith('Pesanan Anda sudah dikirim.');

        $agent = (new SupportAgent())->provider($provider);
        $result = $agent->run('Di mana pesanan saya?');

        $this->assertSame('Pesanan Anda sudah dikirim.', $result->text);
        $this->assertSame(2, $result->steps);
        $this->assertCount(1, $result->toolCalls);
        $this->assertSame('check_order_status', $result->toolCalls[0]['name']);
        $this->assertNull($result->toolCalls[0]['error']);
        $this->assertSame(['order_id' => 42, 'status' => 'shipped'], $result->toolCalls[0]['result']);

        // Tool definition was sent to the provider.
        $firstRequest = $provider->recorded()[0];
        $this->assertSame('check_order_status', $firstRequest->tools[0]['name']);
        $this->assertStringContainsString('Bantu pelanggan dengan singkat dan jelas.', $firstRequest->system);
        $this->assertStringContainsString('Gunakan tools', $firstRequest->system);

        // Second request includes assistant tool call + tool result.
        $secondRequest = $provider->recorded()[1];
        $roles = array_map(static fn ($m): string => $m->role, $secondRequest->messages);
        $this->assertSame(['user', 'assistant', 'tool'], $roles);
        $this->assertSame('call_1', $secondRequest->messages[2]->toolCallId);
    }

    public function test_agent_reports_invalid_tool_arguments_to_model(): void
    {
        $provider = new FakeProvider();
        $provider->respondWithToolCalls([new ToolCall('call_1', 'check_order_status', ['order_id' => 'not-an-int'])]);
        $provider->respondWith('Maaf, saya butuh nomor pesanan.');

        $tool = new CheckOrderTool();
        $agent = (new SupportAgent($tool))->provider($provider);
        $result = $agent->run('Cek pesanan');

        $this->assertSame([], $tool->calls);
        $this->assertNotNull($result->toolCalls[0]['error']);
        $this->assertStringContainsString('must be of type integer', (string) $result->toolCalls[0]['error']);
        $this->assertSame('Maaf, saya butuh nomor pesanan.', $result->text);
    }

    public function test_agent_handles_unknown_tool_gracefully(): void
    {
        $provider = new FakeProvider();
        $provider->respondWithToolCalls([new ToolCall('call_1', 'nonexistent_tool', [])]);
        $provider->respondWith('Done');

        $agent = (new SupportAgent())->provider($provider);
        $result = $agent->run('x');

        $this->assertStringContainsString('not available', (string) $result->toolCalls[0]['error']);
        $this->assertSame('Done', $result->text);
    }

    public function test_agent_requires_confirmation_for_destructive_tools(): void
    {
        $tool = new DeleteAccountTool();
        $provider = new FakeProvider();
        $provider->respondWithToolCalls([new ToolCall('call_1', 'delete_account', ['user_id' => 5])]);
        $provider->respondWith('Dibatalkan.');

        $agent = new class ($tool) extends Agent {
            public function __construct(public DeleteAccountTool $deleteTool = new DeleteAccountTool())
            {
            }

            public function tools(): array
            {
                return [$this->deleteTool];
            }
        };

        $agent->provider($provider)->confirmToolsWith(static fn (Tool $t, array $args): bool => false);
        $result = $agent->run('Hapus akun 5');

        $this->assertSame(0, $tool->runs);
        $this->assertStringContainsString('declined', (string) $result->toolCalls[0]['error']);

        // Approve now.
        $provider2 = new FakeProvider();
        $provider2->respondWithToolCalls([new ToolCall('call_2', 'delete_account', ['user_id' => 5])]);
        $provider2->respondWith('Akun dihapus.');
        $agent2 = new class ($tool) extends Agent {
            public function __construct(public DeleteAccountTool $deleteTool = new DeleteAccountTool())
            {
            }

            public function tools(): array
            {
                return [$this->deleteTool];
            }
        };
        $agent2->provider($provider2)->confirmToolsWith(static fn (Tool $t, array $args): bool => true);
        $result2 = $agent2->run('Hapus akun 5');

        $this->assertSame(1, $tool->runs);
        $this->assertNull($result2->toolCalls[0]['error']);
    }

    public function test_agent_stops_at_max_steps(): void
    {
        $provider = new FakeProvider();

        for ($i = 0; $i < 5; $i++) {
            $provider->respondWithToolCalls([new ToolCall('c' . $i, 'check_order_status', ['order_id' => $i])]);
        }

        $agent = (new SupportAgent())->provider($provider)->maxSteps(2);

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('maximum steps');
        $agent->run('loop');
    }

    public function test_agent_token_budget_stops_run(): void
    {
        $provider = new FakeProvider();
        $provider->push(new AiResponse('', [new ToolCall('c1', 'check_order_status', ['order_id' => 1])], 'tool_calls', ['input_tokens' => 60, 'output_tokens' => 50]));
        $provider->respondWith('never');

        $agent = (new SupportAgent())->provider($provider)->maxTokens(100);

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('token budget');
        $agent->run('loop');
    }

    public function test_agent_stream_formats_sse(): void
    {
        $provider = (new FakeProvider())->respondWith('Streaming works');
        $agent = (new class () extends Agent {
            public function instructions(): string
            {
                return 'You are helpful.';
            }
        })->provider($provider);

        $output = implode('', iterator_to_array($agent->stream('hi'), false));

        $this->assertStringContainsString('"type":"text"', $output);
        $this->assertStringContainsString('"text":"Streamin"', $output);
        $this->assertStringContainsString('"text":"g works"', $output);
        $this->assertStringContainsString('data: [DONE]', $output);
    }

    public function test_structured_output_parses_and_retries_on_invalid_json(): void
    {
        $provider = new FakeProvider();
        $provider->respondWith('not json');
        $provider->respondWith('```json
{"name":"Keyboard","price":59.9}
```');

        $schema = [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string'],
                'price' => ['type' => 'number', 'minimum' => 0],
            ],
            'required' => ['name', 'price'],
        ];

        $result = (new StructuredOutput($provider))->generate('Extract product', $schema);

        $this->assertSame(['name' => 'Keyboard', 'price' => 59.9], $result);
        $this->assertCount(2, $provider->recorded());
        $this->assertSame($schema, $provider->recorded()[0]->responseSchema);
    }

    public function test_structured_output_fails_after_retries(): void
    {
        $provider = new FakeProvider();
        $provider->respondWith('{"name":"Only"}');
        $provider->respondWith('{"name":"Still"}');
        $provider->respondWith('{"name":"Again"}');

        $schema = ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'price' => ['type' => 'number']], 'required' => ['name', 'price']];

        $this->expectException(AiException::class);
        $this->expectExceptionMessage('failed validation');
        (new StructuredOutput($provider, maxRetries: 2))->generate('x', $schema);
    }

    public function test_schema_validator_checks_types_required_and_bounds(): void
    {
        $schema = [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'minLength' => 2],
                'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
                'role' => ['type' => 'string', 'enum' => ['user', 'admin']],
            ],
            'required' => ['name'],
        ];

        $this->assertSame([], SchemaValidator::validate(['name' => 'Ok', 'tags' => ['a'], 'role' => 'admin'], $schema));

        $errors = SchemaValidator::validate(['name' => 'X', 'tags' => [1, 2], 'role' => 'root'], $schema);
        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('$.name', implode(' ', $errors));
        $this->assertStringContainsString('$.tags[0]', implode(' ', $errors));
        $this->assertStringContainsString('$.role', implode(' ', $errors));
    }

    public function test_conversation_persists_history_and_tool_messages(): void
    {
        $store = new ArrayConversationStore();
        $provider = new FakeProvider();
        $provider->respondWithToolCalls([new ToolCall('c1', 'check_order_status', ['order_id' => 7])]);
        $provider->respondWith('Sudah dikirim.');
        $provider->respondWith('Sama seperti sebelumnya.');

        $agent = (new SupportAgent())->provider($provider);
        $conversation = new Conversation($store, 'conv-1', $agent);

        $first = $conversation->send('Cek pesanan 7');
        $this->assertSame('Sudah dikirim.', $first->text);
        $this->assertSame('conv-1', $first->conversationId);

        $history = $conversation->history();
        $roles = array_map(static fn ($m): string => $m->role, $history);
        $this->assertSame(['user', 'assistant', 'tool', 'assistant'], $roles);

        // Second turn sends the full history to the model.
        $second = $conversation->send('Bagaimana tadi?');
        $this->assertSame('Sama seperti sebelumnya.', $second->text);

        $lastRequest = $provider->lastRequest();
        $this->assertNotNull($lastRequest);
        $this->assertSame(5, count($lastRequest->messages));
        $this->assertSame('Cek pesanan 7', $lastRequest->messages[0]->content);
        $this->assertSame('Bagaimana tadi?', $lastRequest->messages[4]->content);

        $this->assertSame(['conv-1'], $store->conversations());
        $conversation->forget();
        $this->assertFalse($store->exists('conv-1'));
    }

    public function test_database_conversation_store_round_trip(): void
    {
        $manager = new DatabaseManager([
            'default' => 'test',
            'connections' => ['test' => ['driver' => 'sqlite', 'database' => ':memory:']],
        ]);
        $connection = $manager->connection();
        $connection->statement('create table ai_conversations (id text primary key, metadata text null, created_at datetime, updated_at datetime)');
        $connection->statement('create table ai_messages (id integer primary key autoincrement, conversation_id text, role text, content text, tool_call_id text null, name text null, tool_calls text null, is_error integer default 0, created_at datetime)');

        $store = new DatabaseConversationStore($connection);
        $store->create('c1', ['user_id' => 1]);
        $store->append('c1', ['role' => 'user', 'content' => 'hi']);
        $store->append('c1', ['role' => 'assistant', 'content' => '', 'tool_calls' => [['id' => 't1', 'name' => 'lookup', 'arguments' => ['q' => 1]]]]);
        $store->append('c1', ['role' => 'tool', 'content' => 'ok', 'tool_call_id' => 't1', 'name' => 'lookup']);

        $messages = $store->messages('c1');
        $this->assertCount(3, $messages);
        $this->assertSame('lookup', $messages[1]['tool_calls'][0]['name']);
        $this->assertSame('t1', $messages[2]['tool_call_id']);
        $this->assertTrue($store->exists('c1'));
        $this->assertSame(['c1'], $store->conversations());

        $store->delete('c1');
        $this->assertFalse($store->exists('c1'));
        $this->assertSame([], $store->messages('c1'));
    }
}
