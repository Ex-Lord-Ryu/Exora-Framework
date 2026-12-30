<?php

declare(strict_types=1);

namespace Exora\Tests\Ai;

use Exora\Ai\Agent;
use Exora\Ai\Provider\FakeProvider;
use Exora\Ai\Tool\Tool;
use Exora\Ai\ToolCall;
use PHPUnit\Framework\TestCase;

/** AI-01 to AI-03 of the 1.11.0 audit. */
class ToolSchemaTest extends TestCase
{
    public function testArgumentsAreCheckedAgainstTheWholeSchema(): void
    {
        $tool = new RefundTool();
        $valid = ['amount' => 50, 'reason' => 'late', 'items' => [['id' => 1]]];

        self::assertNull($tool->validateArguments($valid));
        self::assertNotNull($tool->validateArguments(['amount' => 1000000] + $valid));
        self::assertNotNull($tool->validateArguments(['reason' => 'because'] + $valid));
        self::assertNotNull($tool->validateArguments(['items' => [['id' => 'x']]] + $valid));
        self::assertNotNull($tool->validateArguments($valid + ['admin' => true]));
    }

    public function testAResultThatCannotBeEncodedIsNotReportedAsAFailure(): void
    {
        $tool = new RefundTool(['name' => "\xB1\x31"]);
        $provider = (new FakeProvider())
            ->respondWithToolCalls([new ToolCall('1', 'refund', ['amount' => 5])])
            ->respondWith('done');

        $result = (new RefundAgent($tool))->provider($provider)->run('refund 5');

        // "Failed" would invite the model to do it again.
        self::assertNull($result->toolCalls[0]['error']);
    }

    public function testEachRequestGetsNoMoreThanTheTimeThatIsLeft(): void
    {
        $provider = (new FakeProvider())->respondWith('ok');

        (new RefundAgent(new RefundTool()))->timeout(5)->provider($provider)->run('hi');

        self::assertLessThanOrEqual(5, $provider->lastRequest()?->options['http_timeout'] ?? 60);
    }
}

class RefundTool extends Tool
{
    public function __construct(private readonly mixed $answer = 'ok')
    {
    }

    public function name(): string
    {
        return 'refund';
    }

    public function description(): string
    {
        return 'Refund an order';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'amount' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'reason' => ['type' => 'string', 'enum' => ['late', 'broken']],
                'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]]],
            ],
            'required' => ['amount'],
            'additionalProperties' => false,
        ];
    }

    public function handle(array $arguments): mixed
    {
        return $this->answer;
    }
}

class RefundAgent extends Agent
{
    public function __construct(private readonly ?Tool $tool = null)
    {
    }

    public function tools(): array
    {
        return $this->tool === null ? [] : [$this->tool];
    }
}
