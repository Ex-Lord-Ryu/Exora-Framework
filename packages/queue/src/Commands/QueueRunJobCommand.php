<?php

declare(strict_types=1);

namespace Exora\Queue\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Queue\JobSerializer;

/**
 * Used by queue:work to run one job apart, so it can be ended at its timeout.
 * The worker keeps the queue's records; this only does the work.
 */
class QueueRunJobCommand extends Command
{
    protected string $name = 'queue:run-job';

    protected string $description = 'Run one job handed over by queue:work (internal)';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $file = (string) $input->argument(0, '');

        // Only a file the worker itself just made: its contents are unserialized.
        if (!str_starts_with(basename($file), 'exo') || realpath(dirname($file)) !== realpath(sys_get_temp_dir()) || !is_file($file)) {
            $output->error('This command is run by queue:work.');

            return 1;
        }

        try {
            $payload = unserialize((string) file_get_contents($file), ['allowed_classes' => true]);

            if (!is_array($payload)) {
                throw new \RuntimeException('The job could not be read.');
            }

            (new JobSerializer())->unserialize($payload)->handle();
        } catch (\Throwable $e) {
            file_put_contents($file . '.error', (string) $e);

            return 1;
        }

        return 0;
    }
}
