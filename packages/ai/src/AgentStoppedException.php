<?php

declare(strict_types=1);

namespace Exora\Ai;

/**
 * The run ended early after tools had already acted. The messages tell what was
 * done, so that trying again does not do it twice.
 */
class AgentStoppedException extends AiException
{
    /**
     * @param list<Message> $messages history, the user message, and every step
     */
    public function __construct(string $message, public readonly array $messages, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
