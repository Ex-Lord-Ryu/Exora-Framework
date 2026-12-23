<?php

declare(strict_types=1);

namespace Exora\Ai\Provider;

use Closure;
use Exora\Ai\AiChunk;
use Exora\Ai\AiRequest;
use Exora\Ai\AiResponse;
use Exora\Ai\Contracts\AiProvider;
use Exora\Ai\ToolCall;

/**
 * Scriptable provider for tests: no network, no cost. Register responses or
 * closures that build a response from the request.
 */
class FakeProvider implements AiProvider
{
    /** @var list<AiResponse|Closure(AiRequest): AiResponse> */
    protected array $queue = [];

    /** @var list<AiRequest> */
    protected array $recorded = [];

    public function __construct(protected string $model = 'fake-model')
    {
    }

    public function push(AiResponse|Closure $response): static
    {
        $this->queue[] = $response;

        return $this;
    }

    /**
     * @param list<ToolCall> $toolCalls
     */
    public function respondWith(string $content, array $toolCalls = []): static
    {
        return $this->push(new AiResponse($content, $toolCalls, $toolCalls === [] ? 'stop' : 'tool_calls'));
    }

    /**
     * @param list<ToolCall> $toolCalls
     */
    public function respondWithToolCalls(array $toolCalls, string $content = ''): static
    {
        return $this->push(new AiResponse($content, $toolCalls, 'tool_calls'));
    }

    /**
     * @return list<AiRequest>
     */
    public function recorded(): array
    {
        return $this->recorded;
    }

    public function lastRequest(): ?AiRequest
    {
        $last = end($this->recorded);

        return $last === false ? null : $last;
    }

    public function generate(AiRequest $request): AiResponse
    {
        $this->recorded[] = $request;

        if ($this->queue === []) {
            return new AiResponse('', [], 'stop', ['input_tokens' => 0, 'output_tokens' => 0], $this->model, 'fake-' . count($this->recorded));
        }

        $next = array_shift($this->queue);

        if ($next instanceof Closure) {
            $response = $next($request);

            if (!$response instanceof AiResponse) {
                throw new \RuntimeException('Fake provider closure must return an AiResponse.');
            }

            return $response;
        }

        return $next;
    }

    public function stream(AiRequest $request): iterable
    {
        $response = $this->generate($request);

        if ($response->content !== '') {
            // Emit in small chunks to exercise streaming code paths.
            $chunks = str_split($response->content, 8);

            foreach ($chunks as $chunk) {
                yield AiChunk::text($chunk);
            }
        }

        foreach ($response->toolCalls as $toolCall) {
            yield AiChunk::toolCall($toolCall);
        }

        if ($response->usage !== []) {
            yield AiChunk::usage($response->usage, $response->finishReason);
        }

        yield AiChunk::done($response->finishReason);
    }
}
