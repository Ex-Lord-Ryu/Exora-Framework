<?php

declare(strict_types=1);

use Exora\Scheduler\Schedule;

return function (Schedule $schedule): void {
    $schedule->call(function (): void {
        // Runs every minute; replace with your own task.
    })->everyMinute()->name('example task');
};
