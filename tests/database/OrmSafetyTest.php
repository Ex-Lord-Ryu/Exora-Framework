<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Database\Connection;
use Exora\Database\DatabaseManager;
use Exora\Database\Migrations\Migrator;
use Exora\Database\Orm\Model;
use Exora\Database\Orm\RelationNotFoundException;
use PHPUnit\Framework\TestCase;

/** Regressions from the 1.11.0 audit; the finding's ID is above each test. */
final class OrmSafetyTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $manager = new DatabaseManager(['default' => 'sqlite', 'connections' => [
            'sqlite' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]]);
        Model::setConnectionResolver($manager);
        $this->db = $manager->connection();
        $this->db->statement('create table items (id integer primary key autoincrement, name text, created_at text, updated_at text)');
        $this->db->statement('create table tags (id integer primary key autoincrement, created_at text, updated_at text)');
        $this->db->statement('create table item_tag (item_id integer references items(id), tag_id integer references tags(id))');
    }

    protected function tearDown(): void
    {
        Model::setConnectionResolver(null);
        unset($_GET['page']);
    }

    // DB-01
    public function testReadingAPropertyNamedLikeAModelMethodDoesNotRunIt(): void
    {
        $item = SafetyItem::create(['name' => 'a']);
        $unused = $item->forceDelete ?? null;

        self::assertSame(1, SafetyItem::query()->count(), 'reading $item->forceDelete deleted the row');
    }

    // DB-01
    public function testReadingAPropertyNeverRunsAnActionMethod(): void
    {
        $item = SafetyItem::create(['name' => 'a']);

        foreach (['delete', 'save', 'wipe', 'rename'] as $name) {
            self::assertNull($item[$name]);
            self::assertFalse(isset($item->{$name}));
        }

        self::assertSame(1, SafetyItem::query()->count());
    }

    // DB-01
    public function testRelationNamesCannotRunModelMethods(): void
    {
        SafetyItem::create(['name' => 'a']);

        foreach (['with', 'whereHas', 'withCount'] as $method) {
            try {
                SafetyItem::query()->{$method}('wipe')->get();
                self::fail($method . '() accepted a method that is not a relation');
            } catch (RelationNotFoundException) {
            }
        }

        self::assertSame(1, SafetyItem::query()->count());
    }

    // DB-01
    public function testARelationWithoutAReturnTypeStillWorks(): void
    {
        $item = SafetyItem::create(['name' => 'a']);

        self::assertCount(0, $item->untypedTags);
    }

    // DB-02
    public function testChangingTheKeyDoesNotOverwriteAnotherRow(): void
    {
        $first = SafetyItem::create(['name' => 'first']);
        $second = SafetyItem::create(['name' => 'second']);

        $first->id = $second->id;
        $first->name = 'changed';
        $first->save();

        self::assertSame('second', SafetyItem::findOrFail($second->getKey())->getAttribute('name'));
        self::assertSame(1, $first->getKey(), 'the model must point at its own row again');
    }

    // DB-02
    public function testDeletingAfterChangingTheKeyRemovesTheOwnRow(): void
    {
        $first = SafetyItem::create(['name' => 'first']);
        $second = SafetyItem::create(['name' => 'second']);

        $first->id = $second->id;
        $first->delete();

        self::assertSame('second', SafetyItem::query()->first()?->getAttribute('name'));
    }

    // DB-02
    public function testANaturalKeyCanBeRenamed(): void
    {
        $this->db->statement('create table codes (code text primary key, created_at text, updated_at text)');
        $code = SafetyCode::create(['code' => 'A1']);

        $code->code = 'B2';
        $code->save();

        self::assertSame(['B2'], array_column($this->db->select('select code from codes'), 'code'));
    }

    // DB-03
    public function testConnectionIsUsableAfterAFailedCommit(): void
    {
        $this->db->statement('create table child (p integer references items(id) deferrable initially deferred)');

        try {
            $this->db->transaction(fn (Connection $db) => $db->insert('insert into child values (?)', [999]));
            self::fail('the commit should fail');
        } catch (\PDOException) {
        }

        self::assertFalse($this->db->getPdo()->inTransaction(), 'the transaction is still open');
        $this->db->transaction(fn () => null);
    }
}

/**
 * @property int $id
 * @property string $name
 * @property-read \Exora\Database\Orm\ModelCollection $untypedTags
 */
class SafetyItem extends Model
{
    protected string $table = 'items';

    protected array $fillable = ['name'];

    public function tags(): \Exora\Database\Orm\Relations\BelongsToMany
    {
        return $this->belongsToMany(SafetyTag::class, 'item_tag', 'item_id', 'tag_id');
    }

    /** @return \Exora\Database\Orm\Relations\BelongsToMany */
    public function untypedTags()
    {
        return $this->belongsToMany(SafetyTag::class, 'item_tag', 'item_id', 'tag_id');
    }

    public function wipe(): void
    {
        $this->forceDelete();
    }

    public function rename(string $name): void
    {
        $this->setAttribute('name', $name);
    }
}

class SafetyTag extends Model
{
    protected string $table = 'tags';
}

/**
 * @property string $code
 */
class SafetyCode extends Model
{
    protected string $table = 'codes';

    protected string $primaryKey = 'code';

    protected string $keyType = 'string';

    protected bool $incrementing = false;

    protected array $fillable = ['code'];
}
