<?php

declare(strict_types=1);

namespace Exora\Queue;

use Exora\Redis\Client;

/**
 * Jobs in Redis. Per queue: a list of jobs ready to run, and sorted sets of
 * delayed and reserved ones, scored by when they are due again. Each job is a
 * hash. Every move happens in one script, so two workers never get one job.
 *
 * Jobs are only as safe as the Redis server: turn its persistence on.
 */
class RedisDriver implements QueueDriver
{
    private const PUSH = <<<'LUA'
        local id = redis.call('INCR', KEYS[1])
        redis.call('HMSET', ARGV[1] .. id, 'queue', ARGV[2], 'payload', ARGV[3], 'attempts', 0,
            'max_tries', ARGV[4], 'timeout', ARGV[5], 'backoff', ARGV[6], 'max_exceptions', ARGV[7])
        redis.call('SADD', KEYS[2], ARGV[2])
        if tonumber(ARGV[8]) > tonumber(ARGV[9]) then
            redis.call('ZADD', KEYS[4], ARGV[8], id)
        else
            redis.call('RPUSH', KEYS[3], id)
        end
        return id
        LUA;

    // A worker that died leaves its job reserved; it is handed out again.
    private const POP = <<<'LUA'
        for _, from in ipairs({KEYS[2], KEYS[3]}) do
            for _, id in ipairs(redis.call('ZRANGEBYSCORE', from, '-inf', ARGV[1])) do
                redis.call('ZREM', from, id)
                redis.call('RPUSH', KEYS[1], id)
            end
        end
        local id = redis.call('LPOP', KEYS[1])
        if not id then return nil end
        redis.call('ZADD', KEYS[3], ARGV[2], id)
        redis.call('HINCRBY', ARGV[3] .. id, 'attempts', 1)
        return {id, redis.call('HGETALL', ARGV[3] .. id)}
        LUA;

    private const RELEASE = <<<'LUA'
        if redis.call('ZREM', KEYS[1], ARGV[1]) == 0 then return 0 end
        if tonumber(ARGV[2]) > tonumber(ARGV[3]) then
            redis.call('ZADD', KEYS[2], ARGV[2], ARGV[1])
        else
            redis.call('RPUSH', KEYS[3], ARGV[1])
        end
        return 1
        LUA;

    private readonly string $prefix;

    private readonly JobSerializer $serializer;

    public function __construct(
        private readonly Client $redis,
        ?JobSerializer $serializer = null,
        private readonly int $retryAfter = 90,
    ) {
        $this->prefix = $redis->prefix() . 'queue:';
        $this->serializer = $serializer ?? new JobSerializer();
    }

    public function push(Job $job, ?string $queue = null, int $delay = 0): void
    {
        $queue ??= $job->queue() ?? 'default';
        $now = time();

        $this->redis->script(self::PUSH, [
            $this->prefix . 'id',
            $this->prefix . 'names',
            $this->key($queue, 'ready'),
            $this->key($queue, 'delayed'),
        ], [
            $this->prefix . 'job:',
            $queue,
            serialize($this->serializer->serialize($job)),
            $job->tries,
            $job->timeout,
            $job->backoff,
            $job->maxExceptions,
            $now + max(0, $delay ?: $job->delay()),
            $now,
        ]);
    }

    public function pop(?string $queue = null): ?JobRecord
    {
        $queue ??= 'default';
        $now = time();
        $reply = $this->redis->script(
            self::POP,
            [$this->key($queue, 'ready'), $this->key($queue, 'delayed'), $this->key($queue, 'reserved')],
            [$now, $now + $this->retryAfter, $this->prefix . 'job:'],
        );

        if (!is_array($reply)) {
            return null;
        }

        $id = (int) $reply[0];
        $row = $this->pairs((array) $reply[1]);
        $job = $this->job((string) ($row['payload'] ?? ''));

        // A class that was renamed or removed: keep it for queue:retry and go
        // on with the next one.
        if ($job === null) {
            $message = "Job [{$id}] could not be read and was moved to the failed jobs.";
            error_log($message);
            $this->store($queue, (string) ($row['payload'] ?? ''), $message);
            $this->remove($queue, $id);

            return $this->pop($queue);
        }

        // A job allowed to run longer than retry_after stays reserved that long.
        if ((int) ($row['timeout'] ?? 0) > $this->retryAfter) {
            $this->redis->command('ZADD', $this->key($queue, 'reserved'), 'XX', $now + (int) $row['timeout'], $id);
        }

        return new JobRecord(
            $id,
            $job,
            $queue,
            (int) ($row['attempts'] ?? 1),
            (int) ($row['max_tries'] ?? 1),
            (int) ($row['timeout'] ?? 60),
            (int) ($row['backoff'] ?? 0),
            (int) ($row['max_exceptions'] ?? 1),
            (string) $row['payload'],
        );
    }

    public function delete(JobRecord $record): void
    {
        $this->remove($record->queue, $record->id);
    }

    public function release(JobRecord $record, int $delay = 0): void
    {
        $now = time();
        $this->redis->script(
            self::RELEASE,
            [$this->key($record->queue, 'reserved'), $this->key($record->queue, 'delayed'), $this->key($record->queue, 'ready')],
            [$record->id, $now + max(0, $delay), $now],
        );
    }

    public function fail(JobRecord $record, \Throwable $exception): void
    {
        $this->store(
            $record->queue,
            $record->payload ?? serialize($this->serializer->serialize($record->job)),
            $exception::class . ': ' . $exception->getMessage() . "\n" . $exception->getTraceAsString(),
        );
        $this->delete($record);
    }

    private function store(string $queue, string $payload, string $exception): void
    {
        $id = (int) $this->redis->command('INCR', $this->prefix . 'failed-id');
        $this->redis->command(
            'HSET',
            $this->prefix . 'failed',
            $id,
            serialize(['queue' => $queue, 'payload' => $payload, 'exception' => $exception, 'failed_at' => time()]),
        );
    }

    public function size(?string $queue = null): int
    {
        $queues = $queue === null ? (array) $this->redis->command('SMEMBERS', $this->prefix . 'names') : [$queue];
        $size = 0;

        foreach ($queues as $name) {
            $name = (string) $name;
            $size += (int) $this->redis->command('LLEN', $this->key($name, 'ready'))
                + (int) $this->redis->command('ZCARD', $this->key($name, 'delayed'))
                + (int) $this->redis->command('ZCARD', $this->key($name, 'reserved'));
        }

        return $size;
    }

    public function failedJobs(): array
    {
        $rows = $this->pairs((array) $this->redis->command('HGETALL', $this->prefix . 'failed'));
        krsort($rows, SORT_NUMERIC);
        $records = [];

        foreach ($rows as $id => $stored) {
            $row = (array) @unserialize((string) $stored, ['allowed_classes' => false]);
            $payload = (string) ($row['payload'] ?? '');
            // Keep the failed job listed even if its payload is unreadable.
            $job = $this->job($payload) ?? new class () extends Job {
                public function handle(): void
                {
                }
            };
            $records[] = new JobRecord((int) $id, $job, (string) ($row['queue'] ?? 'default'), 0, 0, 0, 0, 0, $payload);
        }

        return $records;
    }

    public function forgetFailed(int $id): bool
    {
        return (int) $this->redis->command('HDEL', $this->prefix . 'failed', $id) > 0;
    }

    public function clearFailed(): int
    {
        $count = (int) $this->redis->command('HLEN', $this->prefix . 'failed');
        $this->redis->command('DEL', $this->prefix . 'failed');

        return $count;
    }

    private function key(string $queue, string $state): string
    {
        return $this->prefix . $queue . ':' . $state;
    }

    private function remove(string $queue, int $id): void
    {
        $this->redis->command('ZREM', $this->key($queue, 'reserved'), $id);
        $this->redis->command('DEL', $this->prefix . 'job:' . $id);
    }

    private function job(string $payload): ?Job
    {
        try {
            $data = @unserialize($payload, ['allowed_classes' => true]);

            return is_array($data) ? $this->serializer->unserialize($data) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * HGETALL answers name, value, name, value.
     *
     * @param array<mixed> $reply
     *
     * @return array<int|string, mixed>
     */
    private function pairs(array $reply): array
    {
        $pairs = [];

        for ($i = 0; $i + 1 < count($reply); $i += 2) {
            $pairs[(string) $reply[$i]] = $reply[$i + 1];
        }

        return $pairs;
    }
}
