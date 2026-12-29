<?php

declare(strict_types=1);

namespace Exora\Queue;

use Exora\Database\Connection;

/**
 * Database queue driver. Tables:
 *   jobs (id integer pk, queue string indexed, payload text, attempts integer default 0,
 *         max_tries integer, timeout integer, backoff integer, max_exceptions integer,
 *         available_at integer, reserved_at integer nullable, created_at integer)
 *   failed_jobs (id integer pk, queue string, payload text, exception text, failed_at integer)
 */
class DatabaseDriver implements QueueDriver
{
    protected JobSerializer $serializer;

    protected bool $skipLocked = true;

    public function __construct(
        protected Connection $connection,
        protected string $jobsTable = 'jobs',
        protected string $failedTable = 'failed_jobs',
        ?JobSerializer $serializer = null,
        protected int $retryAfter = 90,
    ) {
        $this->serializer = $serializer ?? new JobSerializer();
    }

    /**
     * serialize() marks private and protected properties with NUL bytes, which
     * PostgreSQL text columns reject.
     */
    protected function encode(string $payload): string
    {
        return str_contains($payload, "\0") ? 'base64:' . base64_encode($payload) : $payload;
    }

    protected function decode(string $payload): string
    {
        return str_starts_with($payload, 'base64:') ? (string) base64_decode(substr($payload, 7), true) : $payload;
    }

    public function push(Job $job, ?string $queue = null, int $delay = 0): void
    {
        $now = time();

        $this->connection->table($this->jobsTable)->insert([
            'queue' => $queue ?? $job->queue() ?? 'default',
            'payload' => $this->encode(serialize($this->serializer->serialize($job))),
            'attempts' => 0,
            'max_tries' => $job->tries,
            'timeout' => $job->timeout,
            'backoff' => $job->backoff,
            'max_exceptions' => $job->maxExceptions,
            'available_at' => $now + max(0, $delay ?: $job->delay()),
            'reserved_at' => null,
            'created_at' => $now,
        ]);
    }

    public function pop(?string $queue = null): ?JobRecord
    {
        $queue ??= 'default';
        $this->releaseAbandoned($queue);

        while (($row = $this->retryingDeadlocks(fn (): ?array => $this->reserve($queue))) !== null) {
            try {
                $payload = @unserialize($this->decode((string) $row['payload']), ['allowed_classes' => true]);

                if (!is_array($payload)) {
                    throw new QueueException("Queue payload for job [{$row['id']}] is corrupted.");
                }

                $job = $this->serializer->unserialize($payload);
            } catch (\Throwable $e) {
                // A class that was renamed or removed: keep it for queue:retry
                // and go on with the next one.
                $this->moveUnreadable($row, $e);

                continue;
            }

            return new JobRecord(
                (int) $row['id'],
                $job,
                (string) $row['queue'],
                (int) $row['attempts'],
                (int) $row['max_tries'],
                (int) $row['timeout'],
                (int) $row['backoff'],
                (int) $row['max_exceptions'],
                (string) $row['payload'],
            );
        }

        return null;
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function moveUnreadable(array $row, \Throwable $exception): void
    {
        error_log("Job [{$row['id']}] could not be read and was moved to failed_jobs: {$exception->getMessage()}");

        $this->connection->table($this->failedTable)->insert([
            'queue' => (string) $row['queue'],
            'payload' => (string) $row['payload'],
            'exception' => str_replace("\0", '\0', $exception::class . ': ' . $exception->getMessage()),
            'failed_at' => time(),
        ]);
        $this->connection->table($this->jobsTable)->where('id', '=', $row['id'])->delete();
    }

    /**
     * A worker that died leaves its job reserved; hand it out again.
     * retry_after must be longer than the slowest job.
     */
    protected function releaseAbandoned(string $queue): void
    {
        $limit = time() - $this->retryAfter;
        $ids = [];
        $rows = $this->connection->table($this->jobsTable)
            ->select('id', 'timeout', 'reserved_at')
            ->where('queue', '=', $queue)
            ->where('reserved_at', '<=', $limit)
            ->get();

        foreach ($rows as $row) {
            // A job allowed to run longer than retry_after is still running.
            if ((int) $row['reserved_at'] <= time() - max($this->retryAfter, (int) $row['timeout'])) {
                $ids[] = $row['id'];
            }
        }

        if ($ids === []) {
            return;
        }

        // By primary key, so that other workers' rows are not locked.
        $this->retryingDeadlocks(fn (): int => $this->connection->table($this->jobsTable)
            ->whereIn('id', $ids)
            ->where('reserved_at', '<=', $limit)
            ->update(['reserved_at' => null]));
    }

    /**
     * Takes the next waiting job for this worker.
     *
     * @return array<string, mixed>|null
     */
    protected function reserve(string $queue): ?array
    {
        while (true) {
            $now = time();
            $this->connection->beginTransaction();

            try {
                $query = $this->connection->table($this->jobsTable)
                    ->where('queue', '=', $queue)
                    ->where('available_at', '<=', $now)
                    ->whereNull('reserved_at')
                    ->orderBy('id', 'asc')
                    ->limit(1);

                if ($this->skipLocked) {
                    $query->lockForUpdate(true);
                }

                $row = $query->get()[0] ?? null;

                if ($row === null) {
                    $this->connection->commit();

                    return null;
                }

                $row['attempts'] = (int) $row['attempts'] + 1;

                $updated = $this->connection->table($this->jobsTable)
                    ->where('id', '=', $row['id'])
                    ->whereNull('reserved_at')
                    ->update(['reserved_at' => $now, 'attempts' => $row['attempts']]);

                $this->connection->commit();
            } catch (\Throwable $e) {
                $this->connection->rollBack();

                // MySQL before 8.0 and MariaDB before 10.6 have no SKIP LOCKED.
                if ($this->skipLocked && stripos($e->getMessage(), 'syntax') !== false) {
                    $this->skipLocked = false;

                    continue;
                }

                throw $e;
            }

            // Another worker was quicker: take the one after it.
            if ($updated > 0) {
                return $row;
            }
        }
    }

    /**
     * @template T
     *
     * @param \Closure(): T $operation
     *
     * @return T
     */
    protected function retryingDeadlocks(\Closure $operation): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $operation();
            } catch (\Throwable $e) {
                $busy = preg_match('/deadlock|lock wait timeout|database is locked|40001|40P01/i', $e->getMessage()) === 1;

                if (!$busy || $attempt >= 10) {
                    throw $e;
                }

                usleep(random_int(5_000, 20_000) * $attempt);
            }
        }
    }

    public function delete(JobRecord $record): void
    {
        $this->retryingDeadlocks(fn (): int => $this->connection->table($this->jobsTable)->where('id', '=', $record->id)->delete());
    }

    public function release(JobRecord $record, int $delay = 0): void
    {
        $this->connection->table($this->jobsTable)
            ->where('id', '=', $record->id)
            ->update([
                'reserved_at' => null,
                'available_at' => time() + max(0, $delay),
            ]);
    }

    public function fail(JobRecord $record, \Throwable $exception): void
    {
        $this->connection->table($this->failedTable)->insert([
            'queue' => $record->queue,
            'payload' => $record->payload ?? $this->encode(serialize($this->serializer->serialize($record->job))),
            'exception' => str_replace("\0", '\0', $exception::class . ': ' . $exception->getMessage() . "\n" . $exception->getTraceAsString()),
            'failed_at' => time(),
        ]);

        $this->delete($record);
    }

    public function size(?string $queue = null): int
    {
        $query = $this->connection->table($this->jobsTable);

        if ($queue !== null) {
            $query->where('queue', '=', $queue);
        }

        return $query->count();
    }

    public function failedJobs(): array
    {
        $rows = $this->connection->table($this->failedTable)->orderBy('id', 'desc')->get();
        $records = [];

        foreach ($rows as $row) {
            $job = null;

            try {
                $payload = @unserialize($this->decode((string) $row['payload']), ['allowed_classes' => true]);

                if (is_array($payload)) {
                    $job = $this->serializer->unserialize($payload);
                }
            } catch (\Throwable) {
                // Keep the failed row even if the payload is unreadable.
            }

            $records[] = new JobRecord(
                (int) $row['id'],
                $job ?? new class () extends Job {
                    public function handle(): void
                    {
                    }
                },
                (string) $row['queue'],
                0,
                0,
                0,
                0,
                0,
                (string) $row['payload'],
            );
        }

        return $records;
    }

    public function forgetFailed(int $id): bool
    {
        return $this->connection->table($this->failedTable)->where('id', '=', $id)->delete() > 0;
    }

    public function clearFailed(): int
    {
        return $this->connection->table($this->failedTable)->delete();
    }
}
