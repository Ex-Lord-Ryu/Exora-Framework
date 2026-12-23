<?php

declare(strict_types=1);

namespace Exora\Queue;

/**
 * Sync driver: runs jobs immediately in the current process. Failures bubble
 * up to the caller.
 */
class SyncDriver implements QueueDriver
{
    /** @var list<Job> */
    public array $ran = [];

    public function push(Job $job, ?string $queue = null, int $delay = 0): void
    {
        $this->ran[] = $job;
        $job->handle();
    }

    public function pop(?string $queue = null): ?JobRecord
    {
        return null;
    }

    public function delete(JobRecord $record): void
    {
    }

    public function release(JobRecord $record, int $delay = 0): void
    {
    }

    public function fail(JobRecord $record, \Throwable $exception): void
    {
    }

    public function size(?string $queue = null): int
    {
        return 0;
    }

    public function failedJobs(): array
    {
        return [];
    }

    public function forgetFailed(int $id): bool
    {
        return false;
    }

    public function clearFailed(): int
    {
        return 0;
    }
}
