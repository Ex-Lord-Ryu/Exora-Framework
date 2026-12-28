<?php

declare(strict_types=1);

namespace Exora\Scheduler\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Scheduler\Schedule;

class ScheduleRunCommand extends Command
{
    protected string $name = 'schedule:run';

    protected string $description = 'Run the scheduled tasks that are due';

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
            $output->error('Scheduler is not available. Register SchedulerServiceProvider or bind a Schedule.');

            return 1;
        }

        $due = $schedule->dueEvents();

        if ($due === []) {
            $output->info('No scheduled tasks are due.');

            return 0;
        }

        $ran = 0;
        $failed = 0;

        foreach ($due as $event) {
            try {
                if ($event->run()) {
                    $output->writeln('Ran: ' . $event->getDescription());
                    $ran++;
                } else {
                    $output->comment('Skipped (still running): ' . $event->getDescription());
                }
            } catch (\Throwable $e) {
                $failed++;
                $output->error('Failed: ' . $event->getDescription() . ' — ' . $e->getMessage());
            }
        }

        $output->success("{$ran} scheduled task(s) ran.");

        return $failed === 0 ? 0 : 1;
    }
}
