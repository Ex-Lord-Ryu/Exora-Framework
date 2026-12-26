<?php

declare(strict_types=1);

namespace Exora\Core\Log;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;
use Throwable;

/**
 * Minimal PSR-3 file logger writing daily files: storage/logs/exora-YYYY-MM-DD.log.
 */
class FileLogger extends AbstractLogger
{
    /** @var array<string, int> */
    protected static array $levels = [
        LogLevel::DEBUG => 0,
        LogLevel::INFO => 1,
        LogLevel::NOTICE => 2,
        LogLevel::WARNING => 3,
        LogLevel::ERROR => 4,
        LogLevel::CRITICAL => 5,
        LogLevel::ALERT => 6,
        LogLevel::EMERGENCY => 7,
    ];

    public function __construct(
        protected string $directory,
        protected string $minimumLevel = LogLevel::DEBUG,
        protected string $channel = 'exora',
        // Daily files older than this many days are removed; 0 keeps them all.
        protected int $days = 0,
    ) {
    }

    /**
     * @param array<mixed> $context
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $levelName = is_string($level) ? $level : (string) $level;

        if ((self::$levels[$levelName] ?? 0) < (self::$levels[$this->minimumLevel] ?? 0)) {
            return;
        }

        if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            return;
        }

        $line = sprintf(
            "[%s] %s.%s: %s%s\n",
            date('Y-m-d H:i:s'),
            $this->channel,
            strtoupper($levelName),
            $this->interpolate((string) $message, $context),
            $this->formatException($context['exception'] ?? null),
        );

        // Once a day is enough: when the day's file is about to be started.
        if ($this->days > 0 && !is_file($this->path())) {
            $this->prune();
        }

        @file_put_contents($this->path(), $line, FILE_APPEND | LOCK_EX);
    }

    protected function prune(): void
    {
        $oldest = date('Y-m-d', time() - $this->days * 86400);
        $pattern = '/^' . preg_quote($this->channel, '/') . '-(\d{4}-\d{2}-\d{2})\.log$/';

        foreach (scandir($this->directory) ?: [] as $name) {
            if (preg_match($pattern, $name, $match) === 1 && $match[1] < $oldest) {
                @unlink(rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . $name);
            }
        }
    }

    public function path(): string
    {
        return rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . $this->channel . '-' . date('Y-m-d') . '.log';
    }

    /**
     * @param array<mixed> $context
     */
    protected function interpolate(string $message, array $context): string
    {
        $replace = [];

        foreach ($context as $key => $value) {
            if ($value instanceof Throwable) {
                $replace['{' . $key . '}'] = $value->getMessage();
            } elseif ($value === null || is_scalar($value) || $value instanceof Stringable) {
                $replace['{' . $key . '}'] = (string) $value;
            }
        }

        return strtr($message, $replace);
    }

    protected function formatException(mixed $exception): string
    {
        if (!$exception instanceof Throwable) {
            return '';
        }

        return sprintf(
            "\n%s: %s in %s:%d\n%s",
            $exception::class,
            $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine(),
            $exception->getTraceAsString(),
        );
    }
}
