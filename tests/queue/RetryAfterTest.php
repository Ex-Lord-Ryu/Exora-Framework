<?php

declare(strict_types=1);

namespace Exora\Tests\Queue;

use Exora\Core\Application;
use Exora\Database\DatabaseManager;
use Exora\Database\Schema;
use Exora\Queue\DatabaseDriver;
use Exora\Queue\Job;
use Exora\Queue\QueueManager;
use PHPUnit\Framework\TestCase;

class RetryAfterTest extends TestCase
{
    public function test_a_job_abandoned_by_a_dead_worker_is_picked_up_again(): void
    {
        [$driver, $connection] = $this->driver();
        $driver->push(new NoopJob());
        $first = $driver->pop();
        $this->assertSame(1, $first?->attempts);
        $this->assertSame(1, $driver->size(), 'Still reserved, not gone.');

        $connection->table('jobs')->update(['reserved_at' => time() - 91]);
        $record = $driver->pop();

        $this->assertNotNull($record);
        $this->assertSame(2, $record->attempts);
    }

    public function test_a_job_that_keeps_killing_workers_ends_up_failed(): void
    {
        [$driver, $connection] = $this->driver();
        NoopJob::$runs = 0;
        $job = new NoopJob();
        $job->tries = 2;
        $driver->push($job);
        $connection->table('jobs')->update(['attempts' => 2, 'reserved_at' => time() - 91]);

        (new QueueManager(new Application(sys_get_temp_dir()), [], $driver))->work();

        $this->assertSame(0, NoopJob::$runs);
        $this->assertSame(0, $driver->size());
        $this->assertCount(1, $driver->failedJobs());
    }

    public function test_a_long_job_is_not_handed_out_again_before_its_timeout(): void
    {
        [$driver, $connection] = $this->driver();
        $job = new NoopJob();
        $job->timeout = 300;
        $driver->push($job);
        $driver->pop();

        $connection->table('jobs')->update(['reserved_at' => time() - 91]);
        $this->assertNull($driver->pop());

        $connection->table('jobs')->update(['reserved_at' => time() - 301]);
        $this->assertNotNull($driver->pop());
    }

    public function test_a_worker_stops_when_asked_and_tries_can_be_overridden(): void
    {
        [$driver] = $this->driver();
        NoopJob::$runs = 0;
        $driver->push(new NoopJob());
        $manager = new QueueManager(new Application(sys_get_temp_dir()), [], $driver);

        $this->assertSame(0, $manager->work(stop: static fn (): bool => true));
        $this->assertSame(1, $manager->work(tries: 5));
        $this->assertSame(1, NoopJob::$runs);
    }

    /**
     * @return array{0: DatabaseDriver, 1: \Exora\Database\Connection}
     */
    private function driver(): array
    {
        $manager = new DatabaseManager(['default' => 't', 'connections' => ['t' => ['driver' => 'sqlite', 'database' => ':memory:']]]);
        Schema::setManager($manager);
        $migration = require dirname(__DIR__, 2) . '/skeleton/database/migrations/2026_12_23_000000_create_jobs_table.php';
        $migration->up();

        return [new DatabaseDriver($manager->connection()), $manager->connection()];
    }
}

class NoopJob extends Job
{
    public static int $runs = 0;

    public function handle(): void
    {
        self::$runs++;
    }
}
