<?php

declare(strict_types=1);

use Exora\Core\Application;
use Exora\Queue\Job;
use Exora\Queue\QueueManager;

if (!function_exists('dispatch')) {
    /**
     * Dispatch a job to the configured queue.
     */
    function dispatch(Job $job, ?string $queue = null, int $delay = 0): void
    {
        $app = Application::getInstance();

        if ($app === null || !$app->has(QueueManager::class)) {
            throw new RuntimeException('Queue is not available. Register QueueServiceProvider.');
        }

        $manager = $app->make(QueueManager::class);

        if (!$manager instanceof QueueManager) {
            throw new RuntimeException('Queue is not available.');
        }

        $manager->dispatch($job, $queue, $delay);
    }
}
