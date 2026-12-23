<?php

declare(strict_types=1);

namespace Exora\Tests\Ai;

use Exora\Ai\Agent;
use Exora\Ai\Provider\FakeProvider;
use Exora\Ai\Tool\Tool;
use Exora\Ai\ToolCall;
use PHPUnit\Framework\TestCase;

class ToolSafetyTest extends TestCase
{
    public function test_tool_needing_confirmation_is_refused_without_a_callback(): void
    {
        $tool = new SpyTool();
        $result = $this->run_($tool);

        $this->assertSame(0, $tool->runs);
        $this->assertStringContainsString('confirmation', (string) $result->toolCalls[0]['error']);
    }

    public function test_exception_details_do_not_reach_the_model(): void
    {
        $tool = new SpyTool(confirm: false);
        $result = $this->run_($tool);

        $this->assertSame(1, $tool->runs);
        $this->assertStringNotContainsString('secret', (string) $result->toolCalls[0]['error']);

        foreach ($result->messages as $message) {
            $this->assertStringNotContainsString('secret', $message->content);
        }
    }

    protected function run_(SpyTool $tool): \Exora\Ai\AgentResult
    {
        $provider = new FakeProvider();
        $provider->respondWithToolCalls([new ToolCall('call_1', 'spy', [])]);
        $provider->respondWith('Selesai.');

        $agent = new class () extends Agent {
            public ?SpyTool $spy = null;

            public function tools(): array
            {
                return $this->spy !== null ? [$this->spy] : [];
            }
        };
        $agent->spy = $tool;

        return $agent->provider($provider)->run('x');
    }
}

class SpyTool extends Tool
{
    public int $runs = 0;

    public function __construct(private bool $confirm = true)
    {
    }

    public function name(): string
    {
        return 'spy';
    }

    public function description(): string
    {
        return 'spy';
    }

    public function parameters(): array
    {
        return ['type' => 'object', 'properties' => []];
    }

    public function requiresConfirmation(): bool
    {
        return $this->confirm;
    }

    public function handle(array $arguments): mixed
    {
        $this->runs++;

        throw new \RuntimeException('password=secret at /var/www');
    }
}
