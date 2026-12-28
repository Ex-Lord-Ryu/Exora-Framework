<?php

declare(strict_types=1);

namespace Exora\Queue;

use Exora\Core\Container\Container;
use Exora\Database\DatabaseManager;
use Exora\Redis\Client;

/**
 * Queue manager: push jobs, dispatch to the configured driver, and run the
 * worker loop with retries, backoff, timeout, and failed job storage.
 */
class QueueManager
{
    protected QueueDriver $driver;

    protected JobSerializer $serializer;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        protected Container $container,
        protected array $config = [],
        ?QueueDriver $driver = null,
    ) {
        $this->serializer = new JobSerializer();
        $this->driver = $driver ?? $this->resolveDriver();
    }

    public function driver(): QueueDriver
    {
        return $this->driver;
    }

    public function setDriver(QueueDriver $driver): void
    {
        $this->driver = $driver;
    }

    /**
     * Dispatch a job to the queue.
     */
    public function dispatch(Job $job, ?string $queue = null, int $delay = 0): void
    {
        // The sync driver runs the job here and now.
        if ($this->driver instanceof SyncDriver) {
            try {
                $this->driver->push($job, $queue, $delay);
            } finally {
                $this->releaseLock($job);
            }

            return;
        }

        $this->driver->push($job, $queue, $delay);
    }

    protected function releaseLock(Job $job): void
    {
        if ($job->lockKey === null || !$this->container->has(\Exora\Cache\CacheManager::class)) {
            return;
        }

        $cache = $this->container->make(\Exora\Cache\CacheManager::class);

        if ($cache instanceof \Exora\Cache\CacheManager) {
            $cache->forget($job->lockKey);
        }
    }

    /**
     * Process jobs from the queue. Returns number of jobs processed.
     */
    public function work(?string $queue = null, int $maxJobs = 0, bool $once = false): int
    {
        $processed = 0;

        while ($maxJobs === 0 || $processed < $maxJobs) {
            $record = $this->driver->pop($queue);

            if ($record === null) {
                break;
            }

            $this->process($record);
            $processed++;

            if ($once) {
                break;
            }
        }

        return $processed;
    }

    public function process(JobRecord $record): void
    {
        $job = $record->job;
        $startedAt = microtime(true);

        // Only reachable when earlier attempts never reported back (dead worker).
        if ($record->attempts > max(1, $record->maxTries)) {
            $this->giveUp($record, new QueueException('Job [' . $job::class . '] was abandoned too many times.'));

            return;
        }

        try {
            $job->handle();
        } catch (\Throwable $e) {
            $this->handleFailure($record, $e);

            return;
        }

        // The work is done: a slow job is reported, never run again.
        if ((microtime(true) - $startedAt) > $record->timeout) {
            error_log('Job [' . $job::class . "] took longer than its timeout of {$record->timeout}s.");
        }

        $this->driver->delete($record);
        $this->releaseLock($job);
    }

    protected function handleFailure(JobRecord $record, \Throwable $e): void
    {
        $maxTries = $record->maxTries > 0 ? $record->maxTries : 1;

        if ($record->attempts < $maxTries) {
            $delay = $record->backoff * $record->attempts;
            $this->driver->release($record, $delay);

            return;
        }

        $this->giveUp($record, $e);
    }

    protected function giveUp(JobRecord $record, \Throwable $e): void
    {
        $this->driver->fail($record, $e);
        $this->releaseLock($record->job);

        try {
            $record->job->failed($e);
        } catch (\Throwable) {
            // A failing failed() handler must not crash the worker.
        }
    }

    /**
     * Retry a failed job by its failed_jobs id.
     */
    public function retry(int $id): bool
    {
        foreach ($this->driver->failedJobs() as $failed) {
            if ($failed->id !== $id) {
                continue;
            }

            $job = $failed->job;
            $job->tries = max($job->tries, 1);

            $this->driver->push($job, $failed->queue);
            $this->driver->forgetFailed($id);

            return true;
        }

        return false;
    }

    public function size(?string $queue = null): int
    {
        return $this->driver->size($queue);
    }

    /**
     * @return list<JobRecord>
     */
    public function failedJobs(): array
    {
        return $this->driver->failedJobs();
    }

    protected function resolveDriver(): QueueDriver
    {
        $default = (string) ($this->config['default'] ?? 'sync');
        $connections = $this->config['connections'] ?? [];
        $connection = is_array($connections) ? ($connections[$default] ?? []) : [];
        $driver = is_array($connection) ? (string) ($connection['driver'] ?? $default) : $default;

        if ($driver === 'sync') {
            return new SyncDriver();
        }

        if ($driver === 'database') {
            $manager = $this->container->make(DatabaseManager::class);

            if (!$manager instanceof DatabaseManager) {
                throw new QueueException('DatabaseManager is not available for the database queue driver.');
            }

            $connectionName = is_array($connection) && isset($connection['connection']) ? (string) $connection['connection'] : null;
            $db = $manager->connection($connectionName);

            return new DatabaseDriver(
                $db,
                (string) ($connection['table'] ?? 'jobs'),
                (string) ($connection['failed_table'] ?? 'failed_jobs'),
                $this->serializer,
                (int) ($connection['retry_after'] ?? 90),
            );
        }

        if ($driver === 'redis') {
            $redis = $this->container->make(Client::class);

            if (!$redis instanceof Client) {
                throw new QueueException('Redis is not available for the redis queue driver.');
            }

            return new RedisDriver($redis, $this->serializer, (int) (is_array($connection) ? ($connection['retry_after'] ?? 90) : 90));
        }

        throw new QueueException("Unsupported queue driver [{$driver}].");
    }
}
