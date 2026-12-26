<?php

declare(strict_types=1);

namespace Exora\Tests\Queue;

use Exora\Core\Application;
use Exora\Core\Config\Repository;
use Exora\Database\DatabaseManager;
use Exora\Queue\Commands\QueueFailedCommand;
use Exora\Queue\Commands\QueueFlushCommand;
use Exora\Queue\Commands\QueueRetryCommand;
use Exora\Queue\Commands\QueueWorkCommand;
use Exora\Queue\DatabaseDriver;
use Exora\Queue\Job;
use Exora\Queue\QueueManager;
use Exora\Queue\SyncDriver;
use PHPUnit\Framework\TestCase;

class CounterJob extends Job
{
    public static int $runs = 0;

    public static int $failUntilAttempt = 0;

    public static int $failedCallbacks = 0;

    public function __construct(public string $label = 'job')
    {
    }

    public function handle(): void
    {
        self::$runs++;

        if (self::$runs <= self::$failUntilAttempt) {
            throw new \RuntimeException('Job failed on attempt ' . self::$runs);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        self::$failedCallbacks++;
    }
}

class QueueTest extends TestCase
{
    protected DatabaseManager $manager;

    protected DatabaseDriver $driver;

    protected QueueManager $queue;

    protected function setUp(): void
    {
        CounterJob::$runs = 0;
        CounterJob::$failUntilAttempt = 0;
        CounterJob::$failedCallbacks = 0;

        $this->manager = new DatabaseManager([
            'default' => 'test',
            'connections' => ['test' => ['driver' => 'sqlite', 'database' => ':memory:']],
        ]);
        $connection = $this->manager->connection();
        $schema = $connection->getSchemaBuilder();

        $schema->create('jobs', function ($table): void {
            $table->increments('id');
            $table->string('queue')->index();
            $table->text('payload');
            $table->integer('attempts')->default(0);
            $table->integer('max_tries')->default(3);
            $table->integer('timeout')->default(60);
            $table->integer('backoff')->default(0);
            $table->integer('max_exceptions')->default(1);
            $table->integer('available_at');
            $table->integer('reserved_at')->nullable();
            $table->integer('created_at');
        });

        $schema->create('failed_jobs', function ($table): void {
            $table->increments('id');
            $table->string('queue');
            $table->text('payload');
            $table->text('exception');
            $table->integer('failed_at');
        });

        $this->driver = new DatabaseDriver($connection);
        $this->queue = new QueueManager(new Application(sys_get_temp_dir()), [], $this->driver);
    }

    public function test_sync_driver_runs_job_immediately(): void
    {
        $driver = new SyncDriver();
        $queue = new QueueManager(new Application(sys_get_temp_dir()), [], $driver);

        $queue->dispatch(new CounterJob('now'));

        $this->assertSame(1, CounterJob::$runs);
        $this->assertCount(1, $driver->ran);
    }

    public function test_database_driver_pushes_and_worker_processes_job(): void
    {
        $this->queue->dispatch(new CounterJob('first'));
        $this->queue->dispatch(new CounterJob('second'));

        $this->assertSame(2, $this->queue->size());
        $this->assertSame(0, CounterJob::$runs);

        $processed = $this->queue->work('default');

        $this->assertSame(2, $processed);
        $this->assertSame(2, CounterJob::$runs);
        $this->assertSame(0, $this->queue->size());
    }

    public function test_failed_job_is_retried_until_max_tries_then_moved_to_failed_jobs(): void
    {
        CounterJob::$failUntilAttempt = 99;

        $job = new CounterJob('flaky');
        $job->tries = 2;
        $job->backoff = 0;

        $this->queue->dispatch($job);

        // Attempt 1: released back.
        $this->queue->work('default', 1);
        $this->assertSame(1, CounterJob::$runs);
        $this->assertSame(1, $this->queue->size());
        $this->assertCount(0, $this->queue->failedJobs());

        // Attempt 2: max tries reached -> failed_jobs.
        $this->queue->work('default', 1);
        $this->assertSame(2, CounterJob::$runs);
        $this->assertSame(0, $this->queue->size());
        $this->assertCount(1, $this->queue->failedJobs());
        $this->assertSame(1, CounterJob::$failedCallbacks);
    }

    public function test_job_that_fails_once_then_succeeds_is_processed(): void
    {
        CounterJob::$failUntilAttempt = 1;

        $job = new CounterJob('recover');
        $job->tries = 3;

        $this->queue->dispatch($job);

        $this->queue->work('default', 1); // fails, released
        $this->assertSame(1, CounterJob::$runs);

        $this->queue->work('default', 1); // succeeds
        $this->assertSame(2, CounterJob::$runs);
        $this->assertSame(0, $this->queue->size());
        $this->assertCount(0, $this->queue->failedJobs());
    }

    public function test_delayed_job_is_not_available_until_due(): void
    {
        $this->queue->dispatch(new CounterJob('later'), 'default', 3600);

        $this->assertSame(1, $this->queue->size());
        $this->assertSame(0, $this->queue->work('default', 1));
        $this->assertSame(0, CounterJob::$runs);
    }

    public function test_queue_names_are_isolated(): void
    {
        $this->queue->dispatch(new CounterJob('emails'), 'emails');
        $this->queue->dispatch(new CounterJob('default'));

        $this->assertSame(1, $this->queue->size('emails'));
        $this->assertSame(1, $this->queue->size('default'));
        $this->assertSame(1, $this->queue->work('emails'));
        $this->assertSame(0, $this->queue->size('emails'));
        $this->assertSame(1, $this->queue->size('default'));
    }

    public function test_retry_failed_job_moves_it_back_to_queue(): void
    {
        CounterJob::$failUntilAttempt = 1;

        $job = new CounterJob('retry-me');
        $job->tries = 1;
        $this->queue->dispatch($job);
        $this->queue->work('default', 1);

        $failed = $this->queue->failedJobs();
        $this->assertCount(1, $failed);

        $this->assertTrue($this->queue->retry($failed[0]->id));
        $this->assertSame(0, count($this->queue->failedJobs()));
        $this->assertSame(1, $this->queue->size());

        $this->queue->work('default', 1);
        $this->assertSame(2, CounterJob::$runs);
        $this->assertSame(0, $this->queue->size());
    }

    public function test_console_commands_work_and_retry_and_failed(): void
    {
        $base = sys_get_temp_dir() . '/exora-queue-console-' . uniqid();
        mkdir($base . '/config', 0775, true);
        file_put_contents($base . '/config/queue.php', "<?php return ['default' => 'database', 'connections' => ['database' => ['driver' => 'database']]];");
        file_put_contents($base . '/config/database.php', "<?php return ['default' => 'test', 'connections' => ['test' => ['driver' => 'sqlite', 'database' => ':memory:']]];");

        $app = new Application($base);
        $app->instance('config', new Repository([
            'app' => ['env' => 'testing', 'debug' => true],
            'database' => ['default' => 'test', 'connections' => ['test' => ['driver' => 'sqlite', 'database' => ':memory:']]],
            'queue' => ['default' => 'database', 'connections' => ['database' => ['driver' => 'database']]],
        ]));
        $app->registerProviders(\Exora\Database\DatabaseServiceProvider::class, \Exora\Queue\QueueServiceProvider::class);
        $app->bootstrap();

        $db = $app->make(DatabaseManager::class);
        $this->assertInstanceOf(DatabaseManager::class, $db);

        // The provider no longer creates tables; an app gets them from its migration.
        $migration = require dirname(__DIR__, 2) . '/skeleton/database/migrations/2026_12_23_000000_create_jobs_table.php';
        $this->assertInstanceOf(\Exora\Database\Migrations\Migration::class, $migration);
        $migration->up();

        $manager = $app->make(QueueManager::class);
        $this->assertInstanceOf(QueueManager::class, $manager);

        $job = new CounterJob('cli');
        $job->tries = 1;
        CounterJob::$failUntilAttempt = 99;
        $manager->dispatch($job);

        $console = new \Exora\Console\Application();
        $console->add(new QueueWorkCommand());
        $console->add(new QueueFailedCommand());
        $console->add(new QueueRetryCommand());
        $console->add(new QueueFlushCommand());

        $run = static function (array $argv) use ($console): array {
            $stream = fopen('php://memory', 'r+b');

            if ($stream === false) {
                throw new \RuntimeException('Unable to open memory stream.');
            }

            $output = new \Exora\Console\Output($stream);
            /** @var list<string> $arguments */
            $arguments = ['exora', ...$argv];
            $code = $console->run($arguments, $output);
            rewind($stream);
            $text = (string) stream_get_contents($stream);
            fclose($stream);

            return [$code, $text];
        };

        [$code, $out] = $run(['queue:work', '--once']);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('Processed 1 job(s) ...', $out);

        [$code, $out] = $run(['queue:failed']);
        $this->assertStringContainsString('CounterJob', $out);

        CounterJob::$failUntilAttempt = 0;
        [$code, $out] = $run(['queue:retry', 'all']);
        $this->assertStringContainsString('Retried 1 failed job(s) ...', $out);

        [$code, $out] = $run(['queue:work', '--once']);
        $this->assertStringContainsString('Processed 1 job(s) ...', $out);
        $this->assertSame(0, count($manager->failedJobs()));
    }
}
