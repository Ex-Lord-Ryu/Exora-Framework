<?php

declare(strict_types=1);

namespace Exora\Ai;

/**
 * One streaming chunk. Chunks carry a text delta, a tool call delta, or a
 * final usage/stop marker.
 */
class AiChunk
{
    public const TYPE_TEXT = 'text';
    public const TYPE_TOOL_CALL = 'tool_call';
    public const TYPE_USAGE = 'usage';
    public const TYPE_DONE = 'done';

    /**
     * @param array<string, mixed> $usage
     */
    public function __construct(
        public string $type,
        public string $text = '',
        public ?ToolCall $toolCall = null,
        public array $usage = [],
        public ?string $finishReason = null,
    ) {
    }

    public static function text(string $text): self
    {
        return new self(self::TYPE_TEXT, $text);
    }

    public static function toolCall(ToolCall $toolCall): self
    {
        return new self(self::TYPE_TOOL_CALL, '', $toolCall);
    }

    /**
     * @param array<string, mixed> $usage
     */
    public static function usage(array $usage, ?string $finishReason = null): self
    {
        return new self(self::TYPE_USAGE, '', null, $usage, $finishReason);
    }

    public static function done(?string $finishReason = null): self
    {
        return new self(self::TYPE_DONE, '', null, [], $finishReason);
    }

    public function isText(): bool
    {
        return $this->type === self::TYPE_TEXT;
    }

    public function isDone(): bool
    {
        return $this->type === self::TYPE_DONE;
    }
}
