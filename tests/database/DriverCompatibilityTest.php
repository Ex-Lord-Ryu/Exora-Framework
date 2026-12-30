<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Database\Connection;
use Exora\Database\DatabaseManager;
use Exora\Database\Migrations\MigrationException;
use Exora\Database\Migrations\Migrator;
use Exora\Database\Orm\Model;
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;
use Exora\Database\UniqueConstraintViolationException;
use Exora\Queue\DatabaseDriver;
use Exora\Queue\Job;
use Exora\Validation\Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The same behaviour on every supported database. SQLite always runs; MySQL and
 * PostgreSQL run when EXORA_TEST_MYSQL / EXORA_TEST_PGSQL hold a JSON connection
 * config for a throwaway database (its tables are dropped).
 */
class DriverCompatibilityTest extends TestCase
{
    private const TABLES = ['remember_tokens', 'comments', 'posts', 'articles', 'notes', 'codes', 'jobs', 'failed_jobs', 'migrations'];

    private ?DatabaseManager $manager = null;

    protected function tearDown(): void
    {
        $this->dropTables();
        Schema::setManager(null);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function drivers(): array
    {
        return ['sqlite' => ['sqlite'], 'mysql' => ['mysql'], 'pgsql' => ['pgsql']];
    }

    #[DataProvider('drivers')]
    public function test_schema_and_queries(string $driver): void
    {
        $db = $this->connect($driver);

        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->string('title')->unique();
            $table->text('body')->nullable();
            $table->integer('views')->default(0);
            $table->bigInteger('big')->default(0);
            $table->boolean('active')->default(true);
            $table->float('ratio')->nullable();
            $table->double('score')->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->datetime('published_at')->nullable();
            $table->date('day')->nullable();
            $table->time('at')->nullable();
            $table->json('meta')->nullable();
            $table->enum('status', ['draft', 'live'])->default('draft');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'views']);
        });
        Schema::create('comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
        });

        $this->assertTrue(Schema::hasTable('posts'));
        $this->assertFalse(Schema::hasTable('nothing'));
        $this->assertTrue(Schema::hasColumn('posts', 'title'));

        $id = $db->table('posts')->insertGetId(['title' => 'Hello World', 'views' => 12, 'active' => true, 'price' => '9.50', 'published_at' => new \DateTimeImmutable('2026-01-02 03:04:05'), 'meta' => '{"a":1}']);
        $second = $db->table('posts')->insertGetId(['title' => 'Other', 'active' => false]);
        $this->assertSame($id + 1, $second);
        $db->table('posts')->insert([['title' => 'Three'], ['title' => 'Four']]);

        $row = $db->table('posts')->where('id', '=', $id)->first();
        $this->assertNotNull($row);
        $this->assertSame(1, (int) $row['active']);
        $this->assertStringStartsWith('2026-01-02 03:04:05', (string) $row['published_at']);

        $this->assertSame(1, $db->table('posts')->where('title', 'like', 'hello%')->count(), 'like ignores case');
        $this->assertSame(1, $db->table('posts')->where('views', 'like', '1%')->count(), 'like on a number');
        $this->assertSame(3, $db->table('posts')->where('title', 'not like', 'HELLO%')->count());
        $this->assertSame(1, $db->table('posts')->where('active', false)->count());
        $this->assertCount(2, $db->table('posts')->orderBy('id')->offset(2)->get());
        $this->assertCount(1, $db->table('posts')->orderBy('id')->limit(1)->get());
        $this->assertTrue($db->table('posts')->where('title', 'Other')->exists());
        $this->assertFalse($db->table('posts')->where('title', 'Missing')->exists());

        $db->table('posts')->where('id', '=', $id)->increment('views', 3);
        $this->assertSame(15, (int) $db->table('posts')->sum('views'));

        $db->table('comments')->insert(['post_id' => $id]);
        $db->table('posts')->where('id', '=', $id)->delete();
        $this->assertSame(0, $db->table('comments')->count(), 'cascade');

        $db->beginTransaction();
        $db->table('posts')->insert(['title' => 'kept']);
        $db->beginTransaction();
        $db->table('posts')->insert(['title' => 'discarded']);
        $db->rollBack();
        $db->commit();
        $this->assertTrue($db->table('posts')->where('title', 'kept')->exists());
        $this->assertFalse($db->table('posts')->where('title', 'discarded')->exists());
    }

    #[DataProvider('drivers')]
    public function test_altering_tables_and_custom_keys(string $driver): void
    {
        $db = $this->connect($driver);
        Schema::create('notes', function (Blueprint $table): void {
            $table->id('note_id');
            $table->string('name');
        });
        Schema::table('notes', function (Blueprint $table): void {
            $table->string('extra')->nullable()->index();
            $table->renameColumn('name', 'label');
        });
        $this->assertTrue(Schema::hasColumn('notes', 'extra'));
        $this->assertTrue(Schema::hasColumn('notes', 'label'));
        Schema::rename('notes', 'articles');
        $this->assertTrue(Schema::hasTable('articles'));

        $note = new class () extends Model {
            protected string $table = 'articles';

            protected string $primaryKey = 'note_id';

            /** @var list<string> */
            protected array $fillable = ['label'];

            protected bool $timestamps = false;
        };
        $note->fill(['label' => 'first'])->save();
        $this->assertSame(1, (int) $note->getAttribute('note_id'));

        // A table without a generated key must still accept inserts.
        Schema::create('codes', function (Blueprint $table): void {
            $table->string('code')->primary();
        });
        $db->table('codes')->insertGetId(['code' => 'x']);
        $this->assertSame(1, $db->table('codes')->count());
    }

    #[DataProvider('drivers')]
    public function test_migrations_queue_and_validation(string $driver): void
    {
        $db = $this->connect($driver);
        $migrator = new Migrator($db, dirname(__DIR__, 2) . '/skeleton/database/migrations');
        $this->assertNotEmpty($migrator->run());

        $queue = new DatabaseDriver($db);
        $queue->push(new CompatJob('secret'));
        $record = $queue->pop();
        $this->assertNotNull($record);
        $this->assertInstanceOf(CompatJob::class, $record->job);
        $this->assertSame('secret', $record->job->value());
        $queue->fail($record, new \RuntimeException("boom\0boom"));
        $failed = $queue->failedJobs();
        $this->assertCount(1, $failed);
        $this->assertInstanceOf(CompatJob::class, $failed[0]->job);
        $this->assertSame(0, $queue->size());

        $factory = new Factory($this->manager);
        $this->assertTrue($factory->make(['id' => 'abc'], ['id' => 'exists:failed_jobs,id'])->fails());
        $this->assertTrue($factory->make(['q' => 'new'], ['q' => 'unique:failed_jobs,queue,abc'])->passes());
        $this->assertTrue($factory->make(['q' => 'default'], ['q' => 'unique:failed_jobs,queue'])->fails());

        $migrator->reset();
        $this->assertFalse(Schema::hasTable('jobs'));
    }

    #[DataProvider('drivers')]
    public function test_a_caught_query_error_never_loses_writes_silently(string $driver): void
    {
        $db = $this->connect($driver);

        Schema::create('codes', function (Blueprint $table): void {
            $table->string('code')->primary();
        });

        $threw = false;

        try {
            $db->transaction(function () use ($db): void {
                $db->table('codes')->insert(['code' => 'a']);

                try {
                    $db->table('codes')->insert(['code' => 'a']);
                } catch (UniqueConstraintViolationException) {
                }
            });
        } catch (\PDOException) {
            $threw = true;
        }

        // Either the write is there, or the application was told it is not.
        self::assertSame($threw ? 0 : 1, $db->table('codes')->count());
        self::assertSame($driver === 'pgsql', $threw);
        self::assertSame(0, $db->transactionLevel());

        $db->transaction(fn () => $db->table('codes')->insert(['code' => 'b']));
        self::assertSame($threw ? 1 : 2, $db->table('codes')->count());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function servers(): array
    {
        return ['mysql' => ['mysql'], 'pgsql' => ['pgsql']];
    }

    #[DataProvider('servers')]
    public function test_a_dropped_connection_is_opened_again(string $driver): void
    {
        $db = $this->connect($driver);
        Schema::create('codes', function (Blueprint $table): void {
            $table->string('code')->primary();
        });
        $drop = function () use ($db, $driver): void {
            $other = new Connection(['driver' => $driver, ...(array) json_decode((string) getenv('EXORA_TEST_' . strtoupper($driver)), true)]);
            $id = $db->selectOne($driver === 'mysql' ? 'select connection_id() as id' : 'select pg_backend_pid() as id')['id'] ?? 0;
            $other->statement($driver === 'mysql' ? 'kill ' . (int) $id : 'select pg_terminate_backend(' . (int) $id . ')');
            usleep(300_000);
        };

        $drop();
        self::assertSame(0, $db->table('codes')->count());

        $drop();
        $db->transaction(fn () => $db->table('codes')->insert(['code' => 'a']));
        self::assertSame(1, $db->table('codes')->count());

        // Inside a transaction the earlier writes are gone: the error must show.
        $this->expectException(\PDOException::class);
        $db->transaction(function () use ($db, $drop): void {
            $drop();
            $db->table('codes')->insert(['code' => 'b']);
        });
    }

    #[DataProvider('servers')]
    public function test_a_second_migrate_waits_for_the_first(string $driver): void
    {
        $db = $this->connect($driver);
        $path = sys_get_temp_dir() . '/exora_lock_' . bin2hex(random_bytes(4));
        mkdir($path);
        file_put_contents($path . '/2026_01_01_000000_slow.php', <<<'PHP'
            <?php
            return new class extends \Exora\Database\Migrations\Migration {
                public function up(): void { ($GLOBALS['whileMigrating'])(); }
                public function down(): void {}
            };
            PHP);
        $runs = 0;
        $refused = null;
        $GLOBALS['whileMigrating'] = function () use (&$runs, &$refused, $driver, $path): void {
            if (++$runs > 1) {
                return;
            }

            $other = new Connection(['driver' => $driver, ...(array) json_decode((string) getenv('EXORA_TEST_' . strtoupper($driver)), true)]);

            try {
                (new Migrator($other, $path, lockSeconds: 1))->run();
            } catch (MigrationException $e) {
                $refused = $e->getMessage();
            }
        };

        try {
            (new Migrator($db, $path))->run();
            // The lock is gone once the first one is done.
            self::assertSame([], (new Migrator($db, $path, lockSeconds: 1))->run());
        } finally {
            unlink($path . '/2026_01_01_000000_slow.php');
            rmdir($path);
            unset($GLOBALS['whileMigrating']);
        }

        self::assertSame(1, $runs, 'the migration ran twice');
        self::assertStringContainsString('Another migration', (string) $refused);
    }

    #[DataProvider('servers')]
    public function test_a_primary_key_can_be_added_and_an_indexed_column_dropped(string $driver): void
    {
        $db = $this->connect($driver);
        Schema::create('codes', function (Blueprint $table): void {
            $table->string('code');
            $table->string('slug')->unique();
        });

        Schema::table('codes', fn (Blueprint $table) => $table->primary('code'));
        Schema::table('codes', fn (Blueprint $table) => $table->dropColumn('slug'));

        $db->table('codes')->insert(['code' => 'a']);
        $this->expectException(UniqueConstraintViolationException::class);
        $db->table('codes')->insert(['code' => 'a']);
    }

    private function connect(string $driver): Connection
    {
        $config = ['driver' => 'sqlite', 'database' => ':memory:'];

        if ($driver !== 'sqlite') {
            $json = getenv('EXORA_TEST_' . strtoupper($driver));

            if (!is_string($json) || $json === '') {
                $this->markTestSkipped('EXORA_TEST_' . strtoupper($driver) . ' is not set.');
            }

            $config = ['driver' => $driver, ...(array) json_decode($json, true, 512, JSON_THROW_ON_ERROR)];
        }

        $this->manager = new DatabaseManager(['default' => 't', 'connections' => ['t' => $config]]);
        Schema::setManager($this->manager);
        Model::setConnectionResolver($this->manager);
        $this->dropTables();

        return $this->manager->connection();
    }

    private function dropTables(): void
    {
        if ($this->manager !== null) {
            foreach (self::TABLES as $table) {
                Schema::dropIfExists($table);
            }
        }
    }
}

class CompatJob extends Job
{
    public function __construct(protected string $value = '')
    {
    }

    public function value(): string
    {
        return $this->value;
    }

    public function handle(): void
    {
    }
}
