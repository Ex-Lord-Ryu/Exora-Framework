<?php

declare(strict_types=1);

namespace Exora\Queue;

use Exora\Database\Orm\Model;
use Exora\Database\Orm\ModelCollection;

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

    /**
     * Push this job only once the open database transaction has committed, and
     * not at all when it rolls back.
     */
    public bool $afterCommit = false;

    /** Cache lock to release when this job is done; set by the scheduler. */
    public ?string $lockKey = null;

    /**
     * A saved model is stored as its class and key, so that the job does not
     * keep a copy of the row (password hash and all) and works on what the
     * database holds when it runs.
     *
     * @return array<array-key, mixed>
     */
    public function __serialize(): array
    {
        return array_map($this->pack(...), (array) $this);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function __unserialize(array $data): void
    {
        foreach ($data as $key => $value) {
            // "\0Class\0name" is private, "\0*\0name" protected.
            $parts = explode("\0", (string) $key);
            $name = (string) array_pop($parts);
            $class = isset($parts[1]) && $parts[1] !== '*' ? $parts[1] : static::class;
            $value = $this->unpack($value);

            if (class_exists($class) && property_exists($class, $name)) {
                (new \ReflectionProperty($class, $name))->setValue($this, $value);
            } else {
                $this->{$name} = $value;
            }
        }
    }

    private function pack(mixed $value): mixed
    {
        if ($value instanceof Model && $value->exists() && $value->getKey() !== null) {
            return new ModelReference($value::class, $value->getKey());
        }

        if ($value instanceof ModelCollection) {
            return new ModelCollection(array_map($this->pack(...), $value->models()));
        }

        return is_array($value) ? array_map($this->pack(...), $value) : $value;
    }

    private function unpack(mixed $value): mixed
    {
        if ($value instanceof ModelReference) {
            $query = $value->class::query();
            $model = ($query->getModel()->usesSoftDeletes() ? $query->withTrashed() : $query)->find($value->id);

            return $model ?? throw new QueueException("The {$value->class} with key [{$value->id}] of this job no longer exists.");
        }

        if ($value instanceof ModelCollection) {
            return new ModelCollection(array_map($this->unpack(...), $value->models()));
        }

        return is_array($value) ? array_map($this->unpack(...), $value) : $value;
    }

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
