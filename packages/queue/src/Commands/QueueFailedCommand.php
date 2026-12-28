<?php

declare(strict_types=1);

namespace Exora\Queue\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Queue\QueueManager;

class QueueFailedCommand extends Command
{
    protected string $name = 'queue:failed';

    protected string $description = 'List failed queue jobs';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $app = Application::getInstance();

        if ($app === null) {
            $output->error('Application has not been bootstrapped.');

            return 1;
        }

        $manager = $app->make(QueueManager::class);

        if (!$manager instanceof QueueManager) {
            $output->error('Queue is not available.');

            return 1;
        }

        $failed = $manager->failedJobs();

        if ($failed === []) {
            $output->info('No failed jobs.');

            return 0;
        }

        $rows = [];

        foreach ($failed as $record) {
            $rows[] = [
                (string) $record->id,
                $record->queue,
                $record->job::class,
            ];
        }

        $output->table(['ID', 'Queue', 'Job'], $rows);

        return 0;
    }
}
