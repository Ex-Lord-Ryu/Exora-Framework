<?php

declare(strict_types=1);

namespace Exora\Queue;

/**
 * Runs one job in a PHP process of its own, which can be ended at the timeout.
 * For Windows, where PHP has no pcntl to interrupt a running job.
 */
class IsolatedRunner
{
    /**
     * @param list<string> $command starts "queue:run-job"; the job file is added
     */
    public function __construct(private readonly array $command)
    {
    }

    public function __invoke(Job $job, int $seconds): void
    {
        $file = tempnam(sys_get_temp_dir(), 'exora-job-');

        if ($file === false) {
            throw new QueueException('Could not create a file to hand the job over.');
        }

        try {
            file_put_contents($file, serialize((new JobSerializer())->serialize($job)));
            $this->run($job, $file, $seconds);
        } finally {
            foreach ([$file, $file . '.error'] as $leftover) {
                if (is_file($leftover)) {
                    @unlink($leftover);
                }
            }
        }
    }

    private function run(Job $job, string $file, int $seconds): void
    {
        // What the job prints appears where the worker prints.
        $output = defined('STDOUT') ? STDOUT : ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'];
        $errors = defined('STDERR') ? STDERR : $output;
        $process = proc_open([...$this->command, $file], [0 => ['pipe', 'r'], 1 => $output, 2 => $errors], $pipes);

        if (!is_resource($process)) {
            throw new QueueException('Could not start a process for the job.');
        }

        fclose($pipes[0]);
        $deadline = microtime(true) + $seconds;

        while (($status = proc_get_status($process))['running']) {
            if (microtime(true) >= $deadline) {
                proc_terminate($process, 9);
                proc_close($process);

                throw new JobTimedOutException('Job [' . $job::class . "] was stopped after {$seconds}s.");
            }

            usleep(20_000);
        }

        proc_close($process);

        if ($status['exitcode'] !== 0) {
            $reason = is_file($file . '.error') ? (string) file_get_contents($file . '.error') : "exit code {$status['exitcode']}";

            throw new QueueException('Job [' . $job::class . '] failed: ' . $reason);
        }
    }
}
