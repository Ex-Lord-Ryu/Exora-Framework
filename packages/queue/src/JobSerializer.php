<?php

declare(strict_types=1);

namespace Exora\Queue;

/**
 * Serializes job objects to/from a JSON payload so any driver can store them.
 * Jobs must be serializable (plain properties, no closures).
 */
class JobSerializer
{
    /**
     * @return array<string, mixed>
     */
    public function serialize(Job $job): array
    {
        return [
            'class' => $job::class,
            'data' => $job,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function unserialize(array $payload): Job
    {
        $job = $payload['data'] ?? null;

        if (!$job instanceof Job) {
            throw new QueueException('Queue payload does not contain a valid Job instance.');
        }

        return $job;
    }
}
