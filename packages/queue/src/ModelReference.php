<?php

declare(strict_types=1);

namespace Exora\Queue;

/**
 * Stands for a saved model in a queued job.
 */
class ModelReference
{
    /**
     * @param class-string<\Exora\Database\Orm\Model> $class
     */
    public function __construct(public string $class, public int|string $id)
    {
    }
}
