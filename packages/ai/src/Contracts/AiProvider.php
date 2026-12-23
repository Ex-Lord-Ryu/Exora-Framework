<?php

declare(strict_types=1);

namespace Exora\Ai\Contracts;

use Exora\Ai\AiChunk;
use Exora\Ai\AiRequest;
use Exora\Ai\AiResponse;

/**
 * Provider driver contract. Every provider (Anthropic, OpenAI-compatible, fake)
 * implements this interface.
 */
interface AiProvider
{
    public function generate(AiRequest $request): AiResponse;

    /**
     * @return iterable<AiChunk>
     */
    public function stream(AiRequest $request): iterable;
}
