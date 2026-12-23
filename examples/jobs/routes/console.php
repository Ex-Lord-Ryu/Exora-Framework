<?php

declare(strict_types=1);

use Exora\Scheduler\Schedule;

return function (Schedule $schedule): void {
    $schedule->call(function (): void {
        cache()->put('last_cleanup', date('Y-m-d H:i:s'), 300);
    })->dailyAt('03:00')->name('cleanup cache harian');

    $schedule->call(function (): void {
        cache()->increment('heartbeat');
    })->everyFiveMinutes()->name('heartbeat');
};
