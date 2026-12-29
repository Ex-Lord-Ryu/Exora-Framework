<?php

declare(strict_types=1);

namespace Exora\Queue\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Queue\IsolatedRunner;
use Exora\Queue\QueueManager;

class QueueWorkCommand extends Command
{
    protected string $name = 'queue:work';

    protected string $description = 'Process jobs on the queue';

    protected ?array $accepts = ['queue', 'max-jobs', 'once', 'sleep', 'tries', 'memory', 'in-process'];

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

        // --sleep keeps the worker running, waiting that long when there is nothing.
        $sleep = $input->option('sleep');
        $sleep = is_string($sleep) ? max(1, (int) $sleep) : ($sleep === true ? 3 : 0);
        $tries = $input->option('tries');
        $tries = is_string($tries) ? max(1, (int) $tries) : null;
        $memory = $input->option('memory');
        $memory = is_string($memory) ? (int) $memory : 0;

        $signal = $app->basePath(QueueRestartCommand::FILE);
        $started = $this->restartMark($signal);

        // Ends the worker so that its supervisor starts a fresh one.
        $stop = fn (): bool => ($memory > 0 && memory_get_usage(true) > $memory * 1048576)
            || $this->restartMark($signal) !== $started;

        // Without pcntl a job can only be ended with a process of its own.
        $script = $app->basePath('exora');

        if (!function_exists('pcntl_alarm') && !$input->hasOption('in-process') && is_file($script)) {
            $manager->isolateWith(new IsolatedRunner([PHP_BINARY, $script, 'queue:run-job']));
        }

        $processed = $manager->work($queue, $maxJobs, $once, $sleep, $tries, $stop);
        $output->success("Processed {$processed} job(s).");

        return 0;
    }

    private function restartMark(string $file): string
    {
        return is_file($file) ? (string) file_get_contents($file) : '';
    }
}
