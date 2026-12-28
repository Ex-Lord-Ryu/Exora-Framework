<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Ai\Agent;
use Exora\Ai\Conversation\ArrayConversationStore;
use Exora\Ai\Conversation\Conversation;
use Exora\Ai\Provider\FakeProvider;
use Exora\Ai\ToolCall;
use Exora\Auth\Gate;
use Exora\Auth\User;
use Exora\Cache\ArrayStore;
use Exora\Cache\FileStore;
use Exora\Database\DatabaseManager;
use Exora\Database\Schema\Blueprint;
use Exora\Database\Schema\Grammars\SqliteGrammar;
use Exora\Queue\DatabaseDriver;
use Exora\Queue\Job;
use Exora\Scheduler\Event;
use Exora\Scheduler\Schedule;
use Exora\Validation\Validator;
use PHPUnit\Framework\TestCase;

class ReadableJob extends Job
{
    public function handle(): void
    {
    }
}

class EndlessAgent extends Agent
{
    public function instructions(): string
    {
        return 'Test.';
    }
}

/**
 * The high-severity findings of the 1.6.0 audit.
 */
class AuditHighRegressionTest extends TestCase
{
    private DatabaseManager $manager;

    protected function setUp(): void
    {
        $this->manager = new DatabaseManager([
            'default' => 'sqlite',
            'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:']],
        ]);
        $db = $this->manager->connection();
        $db->statement('create table t (id integer primary key, name text, grp integer)');
        $db->table('t')->insert([['name' => 'a', 'grp' => 1], ['name' => 'a', 'grp' => 1], ['name' => 'b', 'grp' => 2], ['name' => 'c', 'grp' => 3]]);
    }

    public function test_count_with_groups_and_distinct(): void
    {
        $db = $this->manager->connection();

        $this->assertSame(3, $db->table('t')->groupBy('grp')->count());
        $this->assertSame(3, $db->table('t')->select('name')->distinct()->count());
        $this->assertSame(3, $db->table('t')->distinct()->count('name'));
        $this->assertSame(3, $db->table('t')->selectRaw('? as x', [1])->select('grp')->groupBy('grp')->orderBy('grp')->paginate(2, 1)->total());
        $this->assertSame(4, $db->table('t')->selectRaw('? as x', [1])->count());
    }

    public function test_delete_with_a_limit_is_refused(): void
    {
        $db = $this->manager->connection();

        try {
            $db->table('t')->where('grp', 1)->limit(1)->delete();
            $this->fail('A limited delete must not run.');
        } catch (\InvalidArgumentException) {
            $this->assertSame(4, $db->table('t')->count());
        }
    }

    public function test_allowed_columns_hold_inside_closures(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->manager->connection()->table('t')->allowColumns(['name'])->where(function ($query): void {
            $query->where('grp', 1);
        });
    }

    public function test_sqlite_adds_a_foreign_key_with_the_column(): void
    {
        $blueprint = new Blueprint('posts');
        $blueprint->foreignId('user_id')->nullable()->constrained();

        $this->assertStringContainsString('references "users" ("id")', implode(' ', (new SqliteGrammar())->compileAdd($blueprint)));
    }

    public function test_validated_keeps_only_keys_with_rules(): void
    {
        $data = ['items' => [['qty' => 2, 'price' => 1]], 'note' => 'x'];

        $this->assertSame(['items' => [['qty' => 2]]], Validator::make($data, ['items.*.qty' => 'integer'])->validated());
        $this->assertSame(['items' => [['qty' => 2]]], Validator::make($data, ['items' => 'array', 'items.*.qty' => 'integer'])->validated());
        $this->assertSame(['items' => []], Validator::make(['items' => []], ['items' => 'array', 'items.*.qty' => 'integer'])->validated());
    }

    public function test_blank_text_and_impossible_dates_fail(): void
    {
        $this->assertTrue(Validator::make(['a' => '   '], ['a' => 'required'])->fails());

        foreach (['2026-02-31', 'next friday', '2026'] as $date) {
            $this->assertTrue(Validator::make(['d' => $date], ['d' => 'date'])->fails(), $date);
        }

        $this->assertTrue(Validator::make(['d' => '2026-02-28 10:00:00'], ['d' => 'date'])->passes());
    }

    public function test_for_user_null_is_a_guest(): void
    {
        $gate = new Gate(static fn () => User::fromArray(['id' => 1]));
        $gate->define('enter', static fn ($user): bool => $user !== null);

        $this->assertTrue($gate->allows('enter'));
        $this->assertFalse($gate->forUser(null)->allows('enter'));
    }

    public function test_cache_counters_keep_their_lifetime(): void
    {
        $directory = sys_get_temp_dir() . '/exora-cache-' . uniqid();

        foreach ([new ArrayStore(), new FileStore($directory)] as $store) {
            $store->put('n', 1, 1);
            $this->assertSame(2, $store->increment('n'));
            $this->assertFalse($store->add('n', 9));
            sleep(2);
            $this->assertNull($store->get('n'));
            $this->assertTrue($store->add('n', 9));
        }

        array_map('unlink', glob($directory . '/{,.}*[!.]', GLOB_BRACE) ?: []);
        rmdir($directory);
    }

    public function test_an_unreadable_job_is_set_aside(): void
    {
        $db = $this->manager->connection();
        $db->statement('create table jobs (id integer primary key, queue text, payload text, attempts integer, max_tries integer, timeout integer, backoff integer, max_exceptions integer, available_at integer, reserved_at integer, created_at integer)');
        $db->statement('create table failed_jobs (id integer primary key, queue text, payload text, exception text, failed_at integer)');
        $driver = new DatabaseDriver($db);
        $driver->push(new ReadableJob());
        $db->table('jobs')->update(['payload' => 'a:2:{s:5:"class";s:4:"Gone";s:4:"data";O:4:"Gone":0:{}}']);
        $driver->push(new ReadableJob());
        $log = ini_set('error_log', sys_get_temp_dir() . '/exora-queue-test.log');

        try {
            $this->assertInstanceOf(ReadableJob::class, $driver->pop()?->job);
        } finally {
            ini_set('error_log', (string) $log);
        }

        $this->assertSame(1, $db->table('failed_jobs')->count());
    }

    public function test_cron_fields(): void
    {
        $event = static fn (string $cron): Event => (new Event(static function (): void {
        }))->cron($cron);
        $sunday = new \DateTimeImmutable('2026-12-27 00:00');

        $this->assertTrue($event('0 0 * * 7')->matchesCron($sunday));
        $this->assertTrue($event('0 0 * * sun')->matchesCron($sunday));
        $this->assertTrue($event('0 0 * dec *')->matchesCron($sunday));
        $this->assertTrue($event('5/10 * * * *')->matchesCron(new \DateTimeImmutable('2026-12-27 00:25')));
        // The 1st, or a Sunday.
        $this->assertTrue($event('0 0 1 * 0')->matchesCron($sunday));

        foreach (['99 * * * *', '* * * * foo', '*/0 * * * *'] as $bad) {
            try {
                $event($bad);
                $this->fail($bad);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_failing_command_is_not_a_success(): void
    {
        $schedule = new Schedule();
        $schedule->command(escapeshellarg(PHP_BINARY) . ' -r "exit(3);"');

        $this->expectExceptionMessage('exited with code 3');
        $schedule->run();
    }

    public function test_what_the_tools_did_survives_a_stopped_run(): void
    {
        $provider = (new FakeProvider())->respondWithToolCalls([new ToolCall('1', 'nothing', [])]);
        $store = new ArrayConversationStore();
        $conversation = new Conversation($store, 'c', (new EndlessAgent())->provider($provider)->maxSteps(1));

        try {
            $conversation->send('go');
            $this->fail('The run had one step only.');
        } catch (\Exora\Ai\AiException) {
            $this->assertSame(['user', 'assistant', 'tool', 'assistant'], array_column($store->messages('c'), 'role'));
        }
    }
}
