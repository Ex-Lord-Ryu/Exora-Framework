<?php

declare(strict_types=1);

namespace Exora\Queue\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Queue\QueueManager;

class QueueFlushCommand extends Command
{
    protected string $name = 'queue:flush';

    protected string $description = 'Delete all failed queue jobs';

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

        $count = $manager->driver()->clearFailed();
        $output->success("Deleted {$count} failed job(s).");

        return 0;
    }
}
