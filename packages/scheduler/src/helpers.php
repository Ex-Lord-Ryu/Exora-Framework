<?php

declare(strict_types=1);

use Exora\Core\Application;
use Exora\Scheduler\Schedule;

if (!function_exists('schedule')) {
    /**
     * Get the scheduler instance.
     */
    function schedule(): Schedule
    {
        $app = Application::getInstance();

        if ($app === null || !$app->has(Schedule::class)) {
            throw new RuntimeException('Scheduler is not available. Register SchedulerServiceProvider.');
        }

        $schedule = $app->make(Schedule::class);

        if (!$schedule instanceof Schedule) {
            throw new RuntimeException('Scheduler is not available.');
        }

        return $schedule;
    }
}
