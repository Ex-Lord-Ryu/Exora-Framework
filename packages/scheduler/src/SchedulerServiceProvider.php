<?php

declare(strict_types=1);

namespace Exora\Scheduler;

use Exora\Core\Application;
use Exora\Core\ServiceProvider;

class SchedulerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Schedule::class, function (Application $app): Schedule {
            $schedule = new Schedule();
            $file = $app->basePath('routes' . DIRECTORY_SEPARATOR . 'console.php');

            if (is_file($file)) {
                $callback = require $file;

                if (is_callable($callback)) {
                    $callback($schedule);
                }
            }

            return $schedule;
        });

        $this->app->alias(Schedule::class, 'schedule');
    }
}
