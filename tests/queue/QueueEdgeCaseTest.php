<?php

declare(strict_types=1);

namespace Exora\Tests\Queue;

use Exora\Cache\ArrayStore;
use Exora\Cache\CacheManager;
use Exora\Core\Application;
use Exora\Core\Container\Container;
use Exora\Database\Connection;
use Exora\Database\DatabaseManager;
use Exora\Queue\DatabaseDriver;
use Exora\Queue\Job;
use Exora\Queue\QueueManager;
use Exora\Queue\SyncDriver;
use Exora\Scheduler\Event;
use PHPUnit\Framework\TestCase;

/** Edge cases found by the 1.11.0 audit (Q-02 to Q-05). */
class QueueEdgeCaseTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::setInstance(null);
        CommitJob::$ran = [];
    }

    public function testAnUnreadableFailedJobStaysListedInsteadOfCrashingARetry(): void
    {
        $db = new Connection(['driver' => 'sqlite', 'database' => ':memory:']);
        $db->statement('create table jobs (id integer primary key autoincrement, queue text, payload text, attempts integer, max_tries integer, timeout integer, backoff integer, max_exceptions integer, available_at integer, reserved_at integer, created_at integer)');
        $db->statement('create table failed_jobs (id integer primary key autoincrement, queue text, payload text, exception text, failed_at integer)');
        $db->insert('insert into failed_jobs (id, queue, payload, exception, failed_at) values (1, ?, ?, ?, 1)', ['default', 'O:11:"RemovedJob1":0:{}', 'x']);
        $manager = new QueueManager(new Container(), [], new DatabaseDriver($db));

        self::assertFalse($manager->retry(1));
        self::assertSame(1, $db->table('failed_jobs')->count());
        self::assertSame(0, $db->table('jobs')->count());
    }

    public function testAFailingBeforeCallbackReleasesTheOverlapLock(): void
    {
        $this->application();
        $runs = 0;
        $event = (new Event(static function (): void {
        }))->withoutOverlapping();
        $event->before(static function () use (&$runs): void {
            if (++$runs === 1) {
                throw new \RuntimeException('before failed');
            }
        });

        try {
            $event->run();
        } catch (\RuntimeException) {
        }

        self::assertTrue($event->run(), 'the task stayed locked');
    }

    public function testTheOverlapLockLastsAsLongAsAsked(): void
    {
        $store = $this->application();
        $expiresAfter = null;
        $event = (new Event(static function (): void {
        }))->withoutOverlapping(180);
        $event->before(function () use ($store, &$expiresAfter): void {
            $items = (new \ReflectionProperty($store, 'items'))->getValue($store);
            $item = reset($items);
            $expiresAfter = (int) $item['expires_at'] - time();
        });

        $event->run();

        self::assertGreaterThan(10_000, $expiresAfter);
    }

    public function testAnAfterCommitJobWaitsForTheTransaction(): void
    {
        $manager = new DatabaseManager(['default' => 't', 'connections' => ['t' => ['driver' => 'sqlite', 'database' => ':memory:']]]);
        $container = new Container();
        $container->instance(DatabaseManager::class, $manager);
        $queue = new QueueManager($container, [], new SyncDriver());
        $db = $manager->connection();

        $db->transaction(function (Connection $db) use ($queue): void {
            $db->transaction(fn () => $queue->dispatch(new CommitJob('kept')));
            self::assertSame([], CommitJob::$ran, 'ran before the commit');
        });
        self::assertSame(['kept'], CommitJob::ran());

        try {
            $db->transaction(function () use ($queue): void {
                $queue->dispatch(new CommitJob('rolled back'));

                throw new \RuntimeException('no');
            });
        } catch (\RuntimeException) {
        }

        try {
            $db->transaction(function (Connection $db) use ($queue): void {
                try {
                    $db->transaction(function () use ($queue): void {
                        $queue->dispatch(new CommitJob('savepoint undone'));

                        throw new \RuntimeException('no');
                    });
                } catch (\RuntimeException) {
                }
            });
        } catch (\RuntimeException) {
        }

        self::assertSame(['kept'], CommitJob::ran());

        $queue->dispatch(new CommitJob('no transaction'));
        self::assertSame(['kept', 'no transaction'], CommitJob::ran());
    }

    private function application(): ArrayStore
    {
        $store = new ArrayStore();
        $app = new Application(sys_get_temp_dir());
        $app->instance(CacheManager::class, new CacheManager($store));
        Application::setInstance($app);

        return $store;
    }
}

class CommitJob extends Job
{
    public bool $afterCommit = true;

    /** @var list<string> */
    public static array $ran = [];

    public function __construct(private readonly string $name = '')
    {
    }

    public function handle(): void
    {
        self::$ran[] = $this->name;
    }

    /**
     * @return list<string>
     *
     * @phpstan-impure
     */
    public static function ran(): array
    {
        return self::$ran;
    }
}
