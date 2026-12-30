<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Database\Connection;
use Exora\Database\DatabaseManager;
use Exora\Database\Migrations\Migrator;
use Exora\Database\Orm\Model;
use Exora\Database\Orm\Relations\BelongsToMany;
use PHPUnit\Framework\TestCase;

/** Edge cases found by the 1.11.0 audit (DB-04 to DB-09). */
class QueryEdgeCaseTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $manager = new DatabaseManager([
            'default' => 't',
            'connections' => ['t' => ['driver' => 'sqlite', 'database' => ':memory:']],
        ]);
        Model::setConnectionResolver($manager);
        $this->db = $manager->connection();
        $this->db->statement('create table items (id integer primary key autoincrement, name text, created_at text, updated_at text)');
        $this->db->statement('create table tags (id integer primary key)');
        $this->db->statement('create table edge_item_edge_tag (edge_item_id int references items(id), edge_tag_id int references tags(id))');
        $this->db->statement('create table edge_codes (code text primary key, created_at text, updated_at text)');
    }

    protected function tearDown(): void
    {
        unset($_GET['page']);
    }

    public function testFindLooksInTheModelsOwnPrimaryKey(): void
    {
        $this->db->insert("insert into edge_codes (code) values ('A1')");

        self::assertSame('A1', EdgeCode::find('A1')?->getAttribute('code'));
        self::assertSame('A1', EdgeCode::findOrFail('A1')->getAttribute('code'));
        self::assertSame('A1', EdgeCode::query()->find('A1')?->getAttribute('code'));
        self::assertSame('A1', EdgeCode::query()->findOrFail('A1')->getAttribute('code'));
        self::assertNull(EdgeCode::find('B2'));
    }

    public function testSyncAndAttachLeaveNothingBehindWhenOneIdFails(): void
    {
        $item = EdgeItem::create(['name' => 'a']);
        $this->db->insert('insert into tags (id) values (1)');

        foreach (['sync', 'attach'] as $method) {
            try {
                $item->tags()->{$method}([1, 999]);
                self::fail("{$method}() did not report the missing tag.");
            } catch (\PDOException) {
            }

            self::assertSame(0, $this->db->table('edge_item_edge_tag')->count(), $method);
        }
    }

    public function testAHugePageNumberInTheUrlShowsAnEmptyPage(): void
    {
        EdgeItem::create(['name' => 'a']);
        $_GET['page'] = '9223372036854775807';

        $page = EdgeItem::query()->paginate(15);

        self::assertCount(0, $page->items());
        self::assertSame(1, $page->total());
        self::assertCount(0, $this->db->table('items')->forPage(PHP_INT_MAX, 15)->get());
        self::assertSame('', (string) $page->links());
    }

    public function testAFailedRollbackLeavesTheSchemaUnchanged(): void
    {
        $path = sys_get_temp_dir() . '/exora_rollback_' . bin2hex(random_bytes(4));
        mkdir($path);
        file_put_contents($path . '/2026_01_01_000000_half.php', <<<'PHP'
            <?php
            return new class extends \Exora\Database\Migrations\Migration {
                public function up(): void { $GLOBALS['edgeDb']->statement('create table half (id integer)'); }
                public function down(): void { $GLOBALS['edgeDb']->statement('drop table half'); throw new \RuntimeException('boom'); }
            };
            PHP);
        $GLOBALS['edgeDb'] = $this->db;
        $migrator = new Migrator($this->db, $path);
        $migrator->run();

        try {
            $migrator->rollback();
            self::fail('The error of down() was swallowed.');
        } catch (\RuntimeException $e) {
            self::assertSame('boom', $e->getMessage());
        } finally {
            unlink($path . '/2026_01_01_000000_half.php');
            rmdir($path);
            unset($GLOBALS['edgeDb']);
        }

        self::assertTrue($this->db->getSchemaBuilder()->hasTable('half'));
        self::assertSame(0, $this->db->transactionLevel());
    }

    public function testEagerLoadingMoreParentsThanOneQueryCanBind(): void
    {
        $this->db->insert('insert into tags (id) values (1)');
        $this->db->transaction(function (Connection $db): void {
            for ($i = 0; $i < 40000; $i++) {
                $db->insert('insert into items (name) values (?)', ['x']);
            }
        });
        $this->db->insert('insert into edge_item_edge_tag values (40000, 1)');

        $items = EdgeItem::query()->with('tags')->get();

        self::assertSame(40000, $items->count());
        $last = $items->models()[39999];
        self::assertInstanceOf(EdgeItem::class, $last);
        self::assertCount(1, $last->getRelation('tags'));
    }

    public function testABulkInsertLargerThanOneStatementCanBind(): void
    {
        $rows = [];

        for ($i = 0; $i < 40000; $i++) {
            $rows[] = ['name' => 'x'];
        }

        self::assertTrue($this->db->table('items')->insert($rows));
        self::assertSame(40000, $this->db->table('items')->count());
        self::assertSame(0, $this->db->transactionLevel());
    }
}

class EdgeItem extends Model
{
    protected string $table = 'items';

    protected array $fillable = ['name'];

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(EdgeTag::class);
    }
}

class EdgeTag extends Model
{
    protected string $table = 'tags';
}

class EdgeCode extends Model
{
    protected string $table = 'edge_codes';

    protected string $primaryKey = 'code';

    protected bool $incrementing = false;
}
