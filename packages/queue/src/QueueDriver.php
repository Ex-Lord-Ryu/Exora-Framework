<?php

declare(strict_types=1);

namespace Exora\Queue;

/**
 * Queue driver contract.
 */
interface QueueDriver
{
    public function push(Job $job, ?string $queue = null, int $delay = 0): void;

    /**
     * Reserve the next available job, or null when the queue is empty.
     */
    public function pop(?string $queue = null): ?JobRecord;

    public function delete(JobRecord $record): void;

    /**
     * Release a job back to the queue after a failure (with delay).
     */
    public function release(JobRecord $record, int $delay = 0): void;

    /**
     * Move a job to the failed jobs store after its final attempt.
     */
    public function fail(JobRecord $record, \Throwable $exception): void;

    public function size(?string $queue = null): int;

    /**
     * @return list<JobRecord>
     */
    public function failedJobs(): array;

    public function forgetFailed(int $id): bool;

    public function clearFailed(): int;
}
