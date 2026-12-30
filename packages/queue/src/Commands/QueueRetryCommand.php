<?php

declare(strict_types=1);

namespace Exora\Queue\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Queue\QueueManager;

class QueueRetryCommand extends Command
{
    protected string $name = 'queue:retry';

    protected string $description = 'Retry a failed queue job by id (or "all")';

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

        $id = $input->argument(0);

        if ($id === 'all') {
            $count = 0;
            $unreadable = 0;

            foreach ($manager->failedJobs() as $record) {
                if ($manager->retry($record->id)) {
                    $count++;
                } else {
                    $unreadable++;
                }
            }

            $output->success("Retried {$count} failed job(s).");

            if ($unreadable > 0) {
                $output->comment("{$unreadable} could not be read and stayed in the failed jobs.");
            }

            return 0;
        }

        if (!is_string($id) || !ctype_digit($id)) {
            $output->error('Usage: php exora queue:retry <id|all>');

            return 1;
        }

        if (!$manager->retry((int) $id)) {
            $output->error("Failed job [{$id}] was not found, or its class or record no longer exists.");

            return 1;
        }

        $output->success("Failed job [{$id}] pushed back to the queue.");

        return 0;
    }
}
