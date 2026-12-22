<?php

declare(strict_types=1);

namespace Exora\Core\Log;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;

/**
 * Writes log lines to STDERR (CLI, development, or container logs).
 */
class StderrLogger extends AbstractLogger
{
    /** @var resource|null */
    protected $stream;

    /**
     * @param resource|null $stream
     */
    public function __construct($stream = null, protected string $minimumLevel = LogLevel::DEBUG)
    {
        $this->stream = $stream;
    }

    /**
     * @param array<mixed> $context
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $stream = $this->stream ?? (defined('STDERR') ? STDERR : null);

        if (!is_resource($stream)) {
            return;
        }

        fwrite($stream, sprintf("[%s] %s: %s\n", date('Y-m-d H:i:s'), strtoupper((string) $level), (string) $message));
    }
}
