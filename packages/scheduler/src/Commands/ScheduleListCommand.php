<?php

declare(strict_types=1);

namespace Exora\Scheduler\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Scheduler\Schedule;

class ScheduleListCommand extends Command
{
    protected string $name = 'schedule:list';

    protected string $description = 'List all scheduled tasks';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $app = Application::getInstance();

        if ($app === null) {
            $output->error('Application has not been bootstrapped.');

            return 1;
        }

        $schedule = $app->make(Schedule::class);

        if (!$schedule instanceof Schedule) {
            $output->error('Scheduler is not available.');

            return 1;
        }

        $rows = [];

        foreach ($schedule->events() as $event) {
            $rows[] = [$event->expression, $event->getDescription(), $event->withoutOverlapping ? 'yes' : 'no'];
        }

        if ($rows === []) {
            $output->info('No scheduled tasks.');

            return 0;
        }

        $output->table(['Cron', 'Task', 'Without overlapping'], $rows);

        return 0;
    }
}
