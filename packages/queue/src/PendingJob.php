<?php

declare(strict_types=1);

namespace Exora\Queue;

/**
 * A job ready to be pushed: the job object plus queue name and delay.
 */
class PendingJob
{
    public function __construct(
        public Job $job,
        public ?string $queue = null,
        public int $delay = 0,
    ) {
    }
}
