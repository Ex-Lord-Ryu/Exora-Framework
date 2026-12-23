<?php

declare(strict_types=1);

namespace Exora\Queue;

/**
 * A reserved job record as stored by a driver.
 */
class JobRecord
{
    public function __construct(
        public int $id,
        public Job $job,
        public string $queue,
        public int $attempts = 0,
        public int $maxTries = 3,
        public int $timeout = 60,
        public int $backoff = 0,
        public int $maxExceptions = 1,
        public ?string $payload = null,
    ) {
    }
}
