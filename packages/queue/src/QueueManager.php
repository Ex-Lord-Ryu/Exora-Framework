<?php

declare(strict_types=1);

namespace Exora\Queue;

use Exora\Core\Container\Container;
use Exora\Database\Connection;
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

    /** @var (callable(Job, int): void)|null */
    protected $isolate = null;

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
     * Run jobs that have a timeout through this, when PHP cannot interrupt them.
     *
     * @param (callable(Job, int): void)|null $runner
     */
    public function isolateWith(?callable $runner): void
    {
        $this->isolate = $runner;
    }

    /**
     * Dispatch a job to the queue.
     */
    public function dispatch(Job $job, ?string $queue = null, int $delay = 0): void
    {
        $manager = $job->afterCommit && $this->container->has(DatabaseManager::class)
            ? $this->container->make(DatabaseManager::class)
            : null;

        if ($manager instanceof DatabaseManager) {
            $manager->connection()->afterCommit(fn () => $this->push($job, $queue, $delay));

            return;
        }

        $this->push($job, $queue, $delay);
    }

    private function push(Job $job, ?string $queue, int $delay): void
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
    /**
     * @param int                  $sleep    wait this long for more jobs when there are none; 0 stops instead
     * @param int|null             $tries    how often a job may be tried, instead of its own number
     * @param (callable(): bool)|null $stop asked between jobs
     */
    public function work(?string $queue = null, int $maxJobs = 0, bool $once = false, int $sleep = 0, ?int $tries = null, ?callable $stop = null): int
    {
        $processed = 0;

        while ($maxJobs === 0 || $processed < $maxJobs) {
            if ($stop !== null && $stop()) {
                break;
            }

            $record = $this->driver->pop($queue);

            if ($record === null) {
                if ($sleep <= 0 || $once) {
                    break;
                }

                sleep($sleep);
                continue;
            }

            if ($tries !== null) {
                $record = new JobRecord($record->id, $record->job, $record->queue, $record->attempts, $tries, $record->timeout, $record->backoff, $record->maxExceptions, $record->payload);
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

        $levels = $this->transactionLevels();

        try {
            try {
                $this->runWithin($job, $record->timeout);
            } finally {
                // Before the job's result is written, or it joins the leftover.
                $this->rollBackLeftovers($job, $levels);
            }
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

    /**
     * The connections a job can reach, with their transaction depth.
     *
     * @return list<array{Connection, int}>
     */
    private function transactionLevels(): array
    {
        $connections = [];

        if ($this->driver instanceof DatabaseDriver) {
            $connections[] = \Closure::bind(fn (): Connection => $this->connection, $this->driver, DatabaseDriver::class)();
        }

        $manager = $this->container->has(DatabaseManager::class) ? $this->container->make(DatabaseManager::class) : null;

        if ($manager instanceof DatabaseManager) {
            $configured = $manager->getConfig()['connections'] ?? [];

            foreach (array_keys(is_array($configured) ? $configured : []) as $name) {
                // Creating one does not open it.
                $connections[] = $manager->connection((string) $name);
            }
        }

        return array_map(static fn (Connection $db): array => [$db, $db->transactionLevel()], $connections);
    }

    /**
     * A worker reuses its connections: a transaction one job left open would
     * swallow the writes of every job after it.
     *
     * @param list<array{Connection, int}> $levels
     */
    private function rollBackLeftovers(Job $job, array $levels): void
    {
        foreach ($levels as [$connection, $level]) {
            if ($connection->transactionLevel() <= $level) {
                continue;
            }

            error_log('Job [' . $job::class . "] left a transaction open on [{$connection->getName()}]; it was rolled back.");

            while ($connection->transactionLevel() > $level) {
                $connection->rollBack();
            }
        }
    }

    /**
     * Stop a job at its timeout: with pcntl (Linux and macOS), or else by
     * running it in a process of its own, when one was given to isolateWith().
     */
    protected function runWithin(Job $job, int $seconds): void
    {
        if ($seconds > 0 && !function_exists('pcntl_alarm') && $this->isolate !== null) {
            ($this->isolate)($job, $seconds);

            return;
        }

        if ($seconds <= 0 || !function_exists('pcntl_alarm')) {
            $job->handle();

            return;
        }

        $async = pcntl_async_signals(true);
        pcntl_signal(SIGALRM, static function () use ($job, $seconds): never {
            throw new JobTimedOutException('Job [' . $job::class . "] was stopped after {$seconds}s.");
        });
        pcntl_alarm($seconds);

        try {
            $job->handle();
        } finally {
            pcntl_alarm(0);
            pcntl_signal(SIGALRM, SIG_DFL);
            pcntl_async_signals($async);
        }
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
     * Retry a failed job by its failed_jobs id. False when there is no such
     * job, or when its payload cannot be read: then it stays listed.
     */
    public function retry(int $id): bool
    {
        foreach ($this->driver->failedJobs() as $failed) {
            if ($failed->id !== $id) {
                continue;
            }

            $job = $failed->job;

            if ($job instanceof UnreadableJob) {
                return false;
            }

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
