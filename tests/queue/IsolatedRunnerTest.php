<?php

declare(strict_types=1);

namespace Exora\Tests\Queue;

use Exora\Queue\IsolatedRunner;
use Exora\Queue\Job;
use Exora\Queue\JobTimedOutException;
use Exora\Queue\QueueException;
use PHPUnit\Framework\TestCase;

/**
 * The parent side of running a job apart; a small script stands in for the
 * project's "exora queue:run-job".
 */
class IsolatedRunnerTest extends TestCase
{
    private string $script = '';

    protected function tearDown(): void
    {
        @unlink($this->script);
    }

    public function test_success_failure_and_timeout(): void
    {
        $this->runner('exit(0);')(new IdleJob(), 10);

        try {
            $this->runner('file_put_contents($argv[1] . ".error", "boom"); exit(1);')(new IdleJob(), 10);
            $this->fail('No exception.');
        } catch (QueueException $e) {
            $this->assertStringContainsString('failed: boom', $e->getMessage());
        }

        $started = microtime(true);

        try {
            $this->runner('sleep(30);')(new IdleJob(), 1);
            $this->fail('No exception.');
        } catch (JobTimedOutException $e) {
            $this->assertStringContainsString('after 1s', $e->getMessage());
        }

        $this->assertLessThan(15, microtime(true) - $started);
    }

    private function runner(string $code): IsolatedRunner
    {
        $this->script = $this->script ?: (string) tempnam(sys_get_temp_dir(), 'runner');
        file_put_contents($this->script, '<?php ' . $code);

        return new IsolatedRunner([PHP_BINARY, $this->script]);
    }
}

class IdleJob extends Job
{
    public function handle(): void
    {
    }
}
