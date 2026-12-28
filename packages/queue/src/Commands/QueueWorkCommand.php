<?php

declare(strict_types=1);

namespace Exora\Queue\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Queue\QueueManager;

class QueueWorkCommand extends Command
{
    protected string $name = 'queue:work';

    protected string $description = 'Process jobs on the queue';

    protected ?array $accepts = ['queue', 'max-jobs', 'once'];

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

        $queue = $input->option('queue');
        $queue = is_string($queue) ? $queue : null;

        $max = $input->option('max-jobs');
        $maxJobs = is_string($max) ? (int) $max : 0;

        $once = (bool) $input->option('once', false);

        $processed = $manager->work($queue, $maxJobs, $once);
        $output->success("Processed {$processed} job(s).");

        return 0;
    }
}
