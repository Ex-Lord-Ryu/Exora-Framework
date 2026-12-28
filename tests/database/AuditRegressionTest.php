<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Ai\Agent;
use Exora\Ai\Conversation\ArrayConversationStore;
use Exora\Ai\Conversation\Conversation;
use Exora\Ai\Provider\FakeProvider;
use Exora\Auth\User as AuthUser;
use Exora\Console\Application as Console;
use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Container\Container;
use Exora\Database\DatabaseManager;
use Exora\Database\Orm\Model;
use Exora\Database\Orm\SoftDeletes;
use Exora\Queue\DatabaseDriver;
use Exora\Queue\Job;
use Exora\Queue\QueueManager;
use Exora\View\Compiler;
use Exora\View\ViewException;
use PHPUnit\Framework\TestCase;

class AuditItem extends Model
{
    use SoftDeletes;

    protected string $table = 'items';

    protected bool $timestamps = false;

    /** @var list<string> */
    protected array $fillable = ['name', 'owner', 'deleted_at'];
}

class SlowJob extends Job
{
    public static int $runs = 0;

    public int $tries = 3;

    public int $timeout = 0;

    public function handle(): void
    {
        self::$runs++;
        usleep(2000);
    }
}

class AuditAgent extends Agent
{
    public function instructions(): string
    {
        return 'Test.';
    }
}

/**
 * One test per critical finding of the 1.6.0 audit.
 */
class AuditRegressionTest extends TestCase
{
    private DatabaseManager $manager;

    protected function setUp(): void
    {
        $this->manager = new DatabaseManager([
            'default' => 'sqlite',
            'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:']],
        ]);
        Model::setConnectionResolver($this->manager);
        $db = $this->manager->connection();
        $db->statement('create table items (id integer primary key, name text, owner integer, deleted_at text)');
        $db->statement('create table jobs (id integer primary key, queue text, payload text, attempts integer, max_tries integer, timeout integer, backoff integer, max_exceptions integer, available_at integer, reserved_at integer, created_at integer)');
    }

    private function items(): void
    {
        $this->manager->connection()->table('items')->insert([
            ['name' => 'a', 'owner' => 1, 'deleted_at' => null],
            ['name' => 'b', 'owner' => 1, 'deleted_at' => '2026-01-01'],
            ['name' => 'c', 'owner' => 2, 'deleted_at' => null],
        ]);
    }

    public function test_or_where_does_not_escape_soft_deletes_chunk_or_find(): void
    {
        $this->items();
        $query = static fn () => AuditItem::query()->where('owner', 1)->orWhere('owner', 2);

        $this->assertSame(2, $query()->count());
        $this->assertSame(3, $query()->withTrashed()->count());
        $this->assertSame(1, $query()->onlyTrashed()->count());
        $this->assertNull($query()->find(2));

        $seen = [];
        $query()->chunk(1, function ($models) use (&$seen): bool {
            foreach ($models as $model) {
                $seen[] = $model->getAttribute('name');
            }

            return count($seen) < 10;
        });
        $this->assertSame(['a', 'c'], $seen);
    }

    public function test_select_keeps_every_column(): void
    {
        $db = $this->manager->connection();

        $this->assertSame('select "name", "owner" from "items"', $db->table('items')->select('name', 'owner')->toSql());
        $this->assertSame('select "name", "owner" from "items"', $db->table('items')->select(['name', 'owner'])->toSql());
        $this->assertSame('select * from "items"', $db->table('items')->select()->toSql());
    }

    public function test_batch_insert_matches_values_by_column_name(): void
    {
        $db = $this->manager->connection();
        $db->table('items')->insert([['name' => 'x', 'owner' => 1], ['owner' => 2, 'name' => 'y']]);
        $this->assertSame([1 => 'x', 2 => 'y'], $db->table('items')->pluck('name', 'owner'));

        $this->expectException(\InvalidArgumentException::class);
        $db->table('items')->insert([['name' => 'x', 'owner' => 1], ['name' => 'y']]);
    }

    public function test_the_built_in_user_hides_its_secrets(): void
    {
        $user = AuthUser::fromArray(['id' => 1, 'name' => 'A', 'password' => 'hash', 'api_token' => 't', 'remember_token' => 'r']);

        $this->assertSame(['id', 'name'], array_keys($user->toArray()));
    }

    public function test_a_conversation_grows_by_one_exchange_per_turn(): void
    {
        $store = new ArrayConversationStore();
        $provider = (new FakeProvider())->respondWith('one')->respondWith('two')->respondWith('three');
        $conversation = new Conversation($store, 'c', (new AuditAgent())->provider($provider));

        foreach ([2, 4, 6] as $expected) {
            $conversation->send('hi');
            $this->assertCount($expected, $store->messages('c'));
        }
    }

    public function test_a_slow_job_that_succeeded_is_not_run_again(): void
    {
        SlowJob::$runs = 0;
        $driver = new DatabaseDriver($this->manager->connection());
        $queue = new QueueManager(new Container(), [], $driver);
        $driver->push(new SlowJob());
        $log = ini_set('error_log', sys_get_temp_dir() . '/exora-queue-test.log');

        try {
            $record = $driver->pop();
            $this->assertNotNull($record);
            $this->assertSame(1, $record->attempts);
            $queue->process($record);
        } finally {
            ini_set('error_log', (string) $log);
        }

        $this->assertSame(1, SlowJob::$runs);
        $this->assertSame(0, $driver->size());
    }

    public function test_help_and_unknown_options_do_not_run_a_command(): void
    {
        $command = new class () extends Command {
            public int $runs = 0;

            protected string $name = 'wipe';

            protected ?array $accepts = ['force'];

            public function handle(Input $input, Output $output): int
            {
                $this->runs++;

                return 0;
            }
        };
        $console = new Console();
        $console->add($command);
        $stream = fopen('php://memory', 'r+b');
        $this->assertNotFalse($stream);
        $output = new Output($stream);

        $this->assertSame(0, $console->run(['exora', 'wipe', '--help'], $output));
        $this->assertSame(1, $console->run(['exora', 'wipe', '--stpe=1'], $output));
        $this->assertSame(0, $command->runs);
        $this->assertSame(0, $console->run(['exora', 'wipe', '--force'], $output));
        $this->assertSame(1, $command->runs);

        // "exora --version" shows the list, which carries the version.
        $this->assertSame(0, $console->run(['exora', '--version'], $output));
        $this->assertSame(0, $console->run(['exora', '-V'], $output));
    }

    public function test_access_directives_are_compiled_and_switch_is_refused(): void
    {
        $compiler = new Compiler();
        $code = $compiler->compile('@auth a @endauth @guest b @endguest @csrf info@auth.com');

        $this->assertStringContainsString("auth('session')->check()", $code);
        $this->assertStringContainsString('csrf_field()', $code);
        $this->assertStringContainsString('info@auth.com', $code);
        $this->assertStringNotContainsString('@endguest', $code);

        $this->expectException(ViewException::class);
        $compiler->compile('@switch($a) @case(1) @endswitch');
    }
}
