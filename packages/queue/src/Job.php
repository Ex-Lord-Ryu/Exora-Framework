<?php

declare(strict_types=1);

namespace Exora\Queue;

/**
 * Base class for queued jobs. Subclasses implement handle() and may override
 * retry/backoff/timeout settings.
 */
abstract class Job
{
    public int $tries = 3;

    public int $timeout = 60;

    public int $backoff = 0;

    /** @deprecated Has no effect; $tries limits the attempts. */
    public int $maxExceptions = 1;

    /** Cache lock to release when this job is done; set by the scheduler. */
    public ?string $lockKey = null;

    /**
     * Queue name; null uses the default queue.
     */
    public function queue(): ?string
    {
        return null;
    }

    /**
     * Delay in seconds before the job becomes available.
     */
    public function delay(): int
    {
        return 0;
    }

    /**
     * Execute the job.
     */
    abstract public function handle(): void;

    /**
     * Called when the job has exhausted its retries.
     */
    public function failed(?\Throwable $exception): void
    {
    }
}
