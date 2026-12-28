<?php

declare(strict_types=1);

namespace Exora\Core\Log;

use Exora\Core\Application;
use Psr\Log\LoggerInterface;

/**
 * Resolves named log channels: "file" (daily file), "stderr", or "stack".
 */
class LogManager
{
    /** @var array<string, LoggerInterface> */
    protected array $channels = [];

    public function __construct(protected Application $app)
    {
    }

    public function channel(?string $name = null): LoggerInterface
    {
        $name ??= (string) $this->app->config('logging.default', $this->app->runningInConsole() ? 'stderr' : 'file');

        if (!isset($this->channels[$name])) {
            $this->channels[$name] = $this->createChannel($name);
        }

        return $this->channels[$name];
    }

    public function logger(): LoggerInterface
    {
        return $this->channel();
    }

    protected function createChannel(string $name): LoggerInterface
    {
        if ($name === 'stderr') {
            return new StderrLogger(minimumLevel: (string) $this->app->config('logging.level', 'debug'));
        }

        if ($name === 'null') {
            return new class () extends \Psr\Log\AbstractLogger {
                /**
                 * @param array<mixed> $context
                 */
                public function log($level, \Stringable|string $message, array $context = []): void
                {
                }
            };
        }

        $directory = (string) $this->app->config(
            'logging.channels.file.path',
            $this->app->basePath('storage' . DIRECTORY_SEPARATOR . 'logs'),
        );

        return new FileLogger(
            $directory,
            (string) $this->app->config('logging.level', 'debug'),
            days: (int) $this->app->config('logging.days', 0),
        );
    }
}
