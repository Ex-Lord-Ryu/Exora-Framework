<?php

declare(strict_types=1);

namespace Exora\Tests\Queue;

use Exora\Core\Container\Container;
use Exora\Database\Connection;
use Exora\Database\DatabaseManager;
use Exora\Queue\DatabaseDriver;
use Exora\Queue\Job;
use Exora\Queue\QueueManager;
use PHPUnit\Framework\TestCase;

/** Regressions from the 1.11.0 audit; the finding's ID is above each test. */
final class QueueSafetyTest extends TestCase
{
    private string $file;

    private Connection $db;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/exora_audit_' . bin2hex(random_bytes(4)) . '.sqlite';
        $this->db = new Connection(['driver' => 'sqlite', 'database' => $this->file]);
        $this->db->statement('create table jobs (id integer primary key autoincrement, queue text, payload text, attempts integer, max_tries integer, timeout integer, backoff integer, max_exceptions integer, available_at integer, reserved_at integer, created_at integer)');
        $this->db->statement('create table failed_jobs (id integer primary key autoincrement, queue text, payload text, exception text, failed_at integer)');
        $this->db->statement('create table done (n integer)');
        $GLOBALS['safetyQueueDb'] = $this->db;
    }

    protected function tearDown(): void
    {
        $this->db->disconnect();
        @unlink($this->file);
        unset($GLOBALS['safetyQueueDb'], $GLOBALS['safetyOtherDb']);
    }

    // Q-01
    public function testAJobThatLeavesATransactionOpenDoesNotAffectLaterJobs(): void
    {
        $driver = new DatabaseDriver($this->db);
        $manager = new QueueManager(new Container(), [], $driver);
        $driver->push(new SafetyLeakyJob());
        $driver->push(new SafetyGoodJob());

        $manager->work();

        $other = new Connection(['driver' => 'sqlite', 'database' => $this->file]);
        self::assertSame(1, $other->table('done')->count(), 'the second job was never committed');
        self::assertSame(1, $other->table('failed_jobs')->count(), 'the failure was not recorded');
    }

    // Q-01: a connection of the application that is not the queue's own.
    public function testATransactionLeftOnAnotherConnectionIsRolledBack(): void
    {
        $databases = new DatabaseManager(['default' => 'other', 'connections' => [
            'other' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]]);
        $container = new Container();
        $container->instance(DatabaseManager::class, $databases);
        $GLOBALS['safetyOtherDb'] = $databases->connection();
        $driver = new DatabaseDriver($this->db);
        $driver->push(new SafetyLeakyElsewhereJob());

        $log = ini_set('error_log', $this->file . '.log');

        try {
            (new QueueManager($container, [], $driver))->work();

            self::assertSame(0, $databases->connection()->transactionLevel());
            self::assertStringContainsString('transaction open', (string) file_get_contents($this->file . '.log'));
        } finally {
            ini_set('error_log', (string) $log);
            @unlink($this->file . '.log');
        }
    }

    // Q-01: the worker must not end a transaction it did not see a job open.
    public function testATransactionOfTheCallerStaysOpen(): void
    {
        $driver = new DatabaseDriver($this->db);
        $driver->push(new SafetyGoodJob());
        $this->db->beginTransaction();

        (new QueueManager(new Container(), [], $driver))->work();

        self::assertSame(1, $this->db->transactionLevel());
        $this->db->rollBack();
    }
}

class SafetyLeakyJob extends Job
{
    public int $tries = 1;

    public function handle(): void
    {
        $GLOBALS['safetyQueueDb']->beginTransaction();
        throw new \RuntimeException('failed halfway, no rollback');
    }
}

class SafetyLeakyElsewhereJob extends Job
{
    public function handle(): void
    {
        $GLOBALS['safetyOtherDb']->beginTransaction();
    }
}

class SafetyGoodJob extends Job
{
    public function handle(): void
    {
        $GLOBALS['safetyQueueDb']->insert('insert into done values (1)');
    }
}
