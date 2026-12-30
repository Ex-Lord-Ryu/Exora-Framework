<?php

declare(strict_types=1);

namespace Exora\Queue;

/**
 * Stands in for a failed job whose payload cannot be read any more, so it can
 * still be listed and flushed. It is never pushed back: the stored payload stays
 * until the class or the record it needs is there again.
 */
final class UnreadableJob extends Job
{
    public function handle(): void
    {
    }
}
