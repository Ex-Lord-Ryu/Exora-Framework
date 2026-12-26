<?php

declare(strict_types=1);

namespace Exora\Tests\Scheduler;

use Exora\Core\Application;
use Exora\Core\Config\Repository;
use Exora\Queue\Job;
use Exora\Queue\QueueManager;
use Exora\Queue\SyncDriver;
use Exora\Scheduler\Schedule;
use PHPUnit\Framework\TestCase;

class SchedulerTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::setInstance(null);
    }

    public function test_frequency_helpers_set_cron_expressions(): void
    {
        $schedule = new Schedule();

        $this->assertSame('* * * * *', $schedule->call(fn () => null)->everyMinute()->expression);
        $this->assertSame('*/5 * * * *', $schedule->call(fn () => null)->everyFiveMinutes()->expression);
        $this->assertSame('0,30 * * * *', $schedule->call(fn () => null)->everyThirtyMinutes()->expression);
        $this->assertSame('0 * * * *', $schedule->call(fn () => null)->hourly()->expression);
        $this->assertSame('15 * * * *', $schedule->call(fn () => null)->hourlyAt(15)->expression);
        $this->assertSame('0 0 * * *', $schedule->call(fn () => null)->daily()->expression);
        $this->assertSame('30 9 * * *', $schedule->call(fn () => null)->dailyAt('09:30')->expression);
        $this->assertSame('0 0 * * 0', $schedule->call(fn () => null)->weekly()->expression);
        $this->assertSame('0 0 1 * *', $schedule->call(fn () => null)->monthly()->expression);
        $this->assertSame('0 0 1 1 *', $schedule->call(fn () => null)->yearly()->expression);
        $this->assertSame('0 12 * * 1-5', $schedule->call(fn () => null)->cron('0 12 * * 1-5')->expression);
    }

    public function test_cron_matching_minute_hour_day_weekday(): void
    {
        $schedule = new Schedule();
        $event = $schedule->call(fn () => null)->cron('30 14 * * *');

        $this->assertTrue($event->matchesCron(new \DateTimeImmutable('2026-12-23 14:30:00')));
        $this->assertFalse($event->matchesCron(new \DateTimeImmutable('2026-12-23 14:31:00')));
        $this->assertFalse($event->matchesCron(new \DateTimeImmutable('2026-12-23 15:30:00')));

        $every15 = $schedule->call(fn () => null)->cron('*/15 * * * *');
        $this->assertTrue($every15->matchesCron(new \DateTimeImmutable('2026-12-23 10:00:00')));
        $this->assertTrue($every15->matchesCron(new \DateTimeImmutable('2026-12-23 10:15:00')));
        $this->assertFalse($every15->matchesCron(new \DateTimeImmutable('2026-12-23 10:07:00')));

        $weekday = $schedule->call(fn () => null)->cron('0 9 * * 1-5');
        $this->assertTrue($weekday->matchesCron(new \DateTimeImmutable('2026-12-23 09:00:00'))); // Wednesday
        $this->assertFalse($weekday->matchesCron(new \DateTimeImmutable('2026-12-27 09:00:00'))); // Sunday
    }

    public function test_when_and_skip_filters(): void
    {
        $schedule = new Schedule();
        $enabled = false;

        $event = $schedule->call(fn () => null)
            ->everyMinute()
            ->when(function () use (&$enabled): bool {
                return $enabled;
            });

        $now = new \DateTimeImmutable('2026-12-23 10:00:00');
        $this->assertFalse($event->isDue($now));

        $enabled = true;
        $this->assertTrue($event->isDue($now));

        $skipped = $schedule->call(fn () => null)->everyMinute()->skip(fn (): bool => true);
        $this->assertFalse($skipped->isDue($now));
    }

    public function test_run_executes_due_events_only_and_reports_count(): void
    {
        $schedule = new Schedule();
        $runs = [];

        $schedule->call(function () use (&$runs): void {
            $runs[] = 'every-minute';
        })->everyMinute();

        $schedule->call(function () use (&$runs): void {
            $runs[] = 'daily-at-9';
        })->dailyAt('09:00');

        $now = new \DateTimeImmutable('2026-12-23 09:00:00');
        $count = $schedule->run($now);

        $this->assertSame(2, $count);
        $this->assertSame(['every-minute', 'daily-at-9'], $runs);

        $runs = [];
        $count = $schedule->run(new \DateTimeImmutable('2026-12-23 09:01:00'));
        $this->assertSame(1, $count);
        $this->assertSame(['every-minute'], $runs);
    }

    public function test_before_and_after_hooks(): void
    {
        $schedule = new Schedule();
        $order = [];

        $schedule->call(function () use (&$order): void {
            $order[] = 'run';
        })->everyMinute()
            ->before(function () use (&$order): void {
                $order[] = 'before';
            })
            ->after(function () use (&$order): void {
                $order[] = 'after';
            });

        $schedule->run(new \DateTimeImmutable('2026-12-23 10:00:00'));

        $this->assertSame(['before', 'run', 'after'], $order);
    }

    public function test_job_can_be_scheduled(): void
    {
        $app = new Application(sys_get_temp_dir());
        $driver = new SyncDriver();
        $app->instance(QueueManager::class, new QueueManager($app, [], $driver));
        Application::setInstance($app);

        $schedule = new Schedule();
        $schedule->job(ScheduledTestJob::class)->dailyAt('03:00');

        $ran = $schedule->run(new \DateTimeImmutable('2026-12-23 03:00:00'));

        $this->assertSame(1, $ran);
        $this->assertCount(1, $driver->ran);
        $this->assertInstanceOf(ScheduledTestJob::class, $driver->ran[0]);
    }

    public function test_without_overlapping_skips_while_lock_is_held(): void
    {
        $app = new Application(sys_get_temp_dir());
        $app->instance(\Exora\Cache\CacheManager::class, new \Exora\Cache\CacheManager(new \Exora\Cache\ArrayStore()));
        Application::setInstance($app);

        $schedule = new Schedule();
        $runs = 0;
        $event = $schedule->call(function () use (&$runs): void {
            $runs++;
        })->everyMinute()->withoutOverlapping();

        $lockKey = 'schedule:lock:' . sha1($event->getDescription() . '|' . $event->expression);
        $cache = $app->make(\Exora\Cache\CacheManager::class);
        $cache->put($lockKey, time(), 60);

        $this->assertFalse($event->run());
        $this->assertSame(0, $runs);

        $cache->forget($lockKey);
        $this->assertTrue($event->run());
        $this->assertSame(1, $runs);
        // Lock is released after the run.
        $this->assertFalse($cache->has($lockKey));
    }

    public function test_schedule_run_command_runs_due_tasks(): void
    {
        $base = sys_get_temp_dir() . '/exora-scheduler-' . uniqid();
        mkdir($base, 0775, true);

        $app = new Application($base);
        $app->instance('config', new Repository(['app' => ['env' => 'testing', 'debug' => true]]));
        $schedule = new Schedule();
        $ran = 0;
        $schedule->call(function () use (&$ran): void {
            $ran++;
        })->everyMinute();
        $app->instance(Schedule::class, $schedule);
        Application::setInstance($app);

        $console = new \Exora\Console\Application();
        $console->add(new \Exora\Scheduler\Commands\ScheduleRunCommand());
        $console->add(new \Exora\Scheduler\Commands\ScheduleListCommand());

        $stream = fopen('php://memory', 'r+b');

        if ($stream === false) {
            throw new \RuntimeException('Unable to open memory stream.');
        }

        $output = new \Exora\Console\Output($stream);
        /** @var list<string> $arguments */
        $arguments = ['exora', 'schedule:run'];
        $code = $console->run($arguments, $output);
        rewind($stream);
        $text = (string) stream_get_contents($stream);
        fclose($stream);

        $this->assertSame(0, $code);
        $this->assertSame(1, $ran);
        $this->assertStringContainsString('1 scheduled task(s) ran ...', $text);

        $stream = fopen('php://memory', 'r+b');

        if ($stream === false) {
            throw new \RuntimeException('Unable to open memory stream.');
        }

        $output = new \Exora\Console\Output($stream);
        /** @var list<string> $listArguments */
        $listArguments = ['exora', 'schedule:list'];
        $console->run($listArguments, $output);
        rewind($stream);
        $list = (string) stream_get_contents($stream);
        fclose($stream);
        $this->assertStringContainsString('* * * * *', $list);
    }
}

class ScheduledTestJob extends Job
{
    public function handle(): void
    {
    }
}
