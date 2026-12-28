<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Core\Env\Dotenv;
use Exora\Core\Log\StderrLogger;
use Exora\Core\Support\Str;
use Exora\Database\DatabaseManager;
use Exora\Database\Migrations\Migrator;
use Exora\Database\Orm\Model;
use Exora\Database\Orm\SoftDeletes;
use Exora\Database\Schema\Blueprint;
use Exora\Database\Schema\Grammars\MySqlGrammar;
use Exora\Http\Router\Route;
use Exora\Pdf\PdfException;
use Exora\Pdf\Templates\PaymentReceipt;
use Exora\Queue\Job;
use Exora\Queue\QueueException;
use Exora\Session\ArraySessionStore;
use Exora\Session\Session;
use Exora\Session\SessionConfig;
use Exora\Validation\Validator;
use Exora\View\Compiler;
use PHPUnit\Framework\TestCase;

class QueuedThing extends Model
{
    use SoftDeletes;

    protected string $table = 'things';

    protected bool $timestamps = false;
}

class CarriesModel extends Job
{
    /**
     * @param list<QueuedThing> $more
     */
    public function __construct(public readonly QueuedThing $thing, private array $more = [])
    {
    }

    public function names(): string
    {
        return implode(',', array_map(static fn (QueuedThing $t): string => (string) $t->getAttribute('name'), [$this->thing, ...$this->more]));
    }

    public function handle(): void
    {
    }
}

/**
 * The medium-severity findings of the 1.6.0 audit.
 */
class AuditMediumTest extends TestCase
{
    private DatabaseManager $manager;

    protected function setUp(): void
    {
        $this->manager = new DatabaseManager(['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:']]]);
        Model::setConnectionResolver($this->manager);
        $db = $this->manager->connection();
        $db->statement('create table things (id integer primary key, name text, secret text, deleted_at text)');
        $db->table('things')->insert([['name' => 'a', 'secret' => 's3cr3t', 'deleted_at' => null], ['name' => 'b', 'secret' => 'x', 'deleted_at' => null]]);
    }

    public function test_where_null_and_aliased_closures(): void
    {
        $db = $this->manager->connection();

        $this->assertSame(2, $db->table('things')->where('deleted_at', null)->count());
        $this->assertSame(0, $db->table('things')->where('deleted_at', '!=', null)->count());
        $this->assertSame(1, $db->table('things')->from('things', 'i')->where(static function ($query): void {
            $query->where('i.name', 'a');
        })->count());
    }

    public function test_a_job_keeps_the_key_of_a_model_only(): void
    {
        $job = new CarriesModel(QueuedThing::findOrFail(1), [QueuedThing::findOrFail(2)]);
        $stored = serialize($job);
        $this->assertStringNotContainsString('s3cr3t', $stored);

        $this->manager->connection()->table('things')->where('id', 1)->update(['name' => 'new', 'deleted_at' => '2026-01-01']);
        $loaded = unserialize($stored);
        $this->assertSame('new,b', $loaded->names());

        $this->manager->connection()->table('things')->where('id', 1)->delete();
        $this->expectException(QueueException::class);
        unserialize($stored);
    }

    public function test_validation_edges(): void
    {
        $this->assertTrue(Validator::make(['n' => '99999999999999999999'], ['n' => 'integer'])->fails());
        $this->assertTrue(Validator::make(['n' => '-007'], ['n' => 'integer'])->passes());
        $validator = Validator::make(['id' => ['x']], ['id' => 'integer|exists:things,id'], db: $this->manager);
        $this->assertCount(1, $validator->errors()->toArray()['id']);
    }

    public function test_dotenv_route_and_inflection(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents((string) $file, "AUDIT_QUOTED=\"a # b\" # comment\n");
        Dotenv::load((string) $file);
        unlink((string) $file);
        $this->assertSame('a # b', Dotenv::get('AUDIT_QUOTED'));

        $this->assertSame(['id' => 'AB C'], (new Route(['GET'], '/p/{id}', static fn (): string => ''))->match('/p/AB%20C'));

        foreach (['address' => 'addresses', 'status' => 'statuses', 'house' => 'houses', 'box' => 'boxes', 'user' => 'users'] as $one => $many) {
            $this->assertSame($many, Str::plural($one));
            $this->assertSame($one, Str::singular($many));
            $this->assertSame($one, Str::singular($one));
        }
    }

    public function test_two_requests_do_not_overwrite_each_other(): void
    {
        $store = new ArraySessionStore();
        $store->write(str_repeat('a', 40), ['start' => 1], 10);
        $open = function () use ($store): Session {
            $session = new Session($store, new SessionConfig(domain: 'example.com'));
            $session->start(\Exora\Http\Request::create('/', cookies: ['exora_session' => str_repeat('a', 40)]));

            return $session;
        };
        $first = $open();
        $second = $open();
        $first->put('one', 1);
        $second->put('two', 2);
        $first->save();
        $second->save();

        $this->assertSame([1, 2], [$open()->get('one'), $open()->get('two')]);
        $this->assertStringContainsString('Domain=example.com', $first->cookieHeader());

        $third = $open();
        $open()->invalidate();
        $third->put('three', 3);
        $third->save();
        $this->assertSame([], $store->read(str_repeat('a', 40)));
    }

    public function test_a_failed_migration_leaves_nothing_behind(): void
    {
        $path = sys_get_temp_dir() . '/exora-migration-' . uniqid();
        mkdir($path);
        $db = $this->manager->connection();
        $GLOBALS['auditDb'] = $db;
        file_put_contents($path . '/2026_01_01_000000_broken.php', '<?php return new class () extends \Exora\Database\Migrations\Migration { public function up(): void { $GLOBALS["auditDb"]->statement("create table half (id integer)"); throw new \RuntimeException("boom"); } public function down(): void {} };');

        try {
            (new Migrator($db, $path))->run();
            $this->fail('The migration throws.');
        } catch (\RuntimeException) {
            $this->assertSame([], $db->select("select name from sqlite_master where name = 'half'"));
        } finally {
            unlink($path . '/2026_01_01_000000_broken.php');
            rmdir($path);
            unset($GLOBALS['auditDb']);
        }
    }

    public function test_mysql_schema_edges(): void
    {
        $blueprint = new Blueprint(str_repeat('t', 40));
        $blueprint->string('a')->default('x\\');
        $blueprint->timestamp('at');
        $blueprint->longText('body');
        $blueprint->index([str_repeat('c', 40), 'd']);
        $sql = implode(' ', (new MySqlGrammar())->compileAdd($blueprint));

        $this->assertStringContainsString("'x\\\\'", $sql);
        $this->assertStringContainsString('`at` datetime', $sql);
        $this->assertStringContainsString('`body` longtext', $sql);
        preg_match('/create index `([^`]+)`/', $sql, $match);
        $this->assertLessThanOrEqual(64, strlen($match[1] ?? str_repeat('x', 99)));
    }

    public function test_inline_php_before_a_block(): void
    {
        $code = (new Compiler())->compile("@php(\$a = 1)\n<p></p>\n@php \$b = 2; @endphp");
        ob_start();
        $values = eval('?>' . $code . '<?php return [$a ?? null, $b ?? null];');
        ob_end_clean();

        $this->assertSame([1, 2], $values);
    }

    public function test_stderr_log_level_and_pdf_numbers(): void
    {
        $stream = fopen('php://memory', 'r+b');
        $this->assertNotFalse($stream);
        $logger = new StderrLogger($stream, 'error');
        $logger->debug('quiet');
        $logger->error('loud');
        rewind($stream);
        $this->assertStringNotContainsString('quiet', (string) stream_get_contents($stream));

        $this->expectException(PdfException::class);
        \Exora\Pdf\Pdf::template(new PaymentReceipt(['number' => '1', 'amount' => '1.500.000', 'received_from' => 'A', 'for' => 'B']))->output();
    }
}
