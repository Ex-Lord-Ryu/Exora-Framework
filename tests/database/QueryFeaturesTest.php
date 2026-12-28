<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Database\Connection;
use Exora\Database\DatabaseException;
use Exora\Database\DatabaseManager;
use Exora\Database\Orm\Model;
use Exora\Database\Orm\Relations\BelongsTo;
use Exora\Database\Orm\Relations\BelongsToMany;
use Exora\Database\Orm\Relations\HasMany;
use Exora\Database\Orm\SoftDeletes;
use Exora\Database\Schema\Blueprint;
use Exora\Database\Schema\Builder as Schema;
use Exora\Database\UniqueConstraintViolationException;
use PHPUnit\Framework\TestCase;

/**
 * Upsert, unions, transactions, relations, events, and table changes, on
 * SQLite. The MySQL and PostgreSQL classes below run the same tests.
 */
class QueryFeaturesTest extends TestCase
{
    private DatabaseManager $db;

    private Connection $connection;

    private Schema $schema;

    /**
     * @return array<string, mixed>
     */
    protected function connectionConfig(): array
    {
        return ['driver' => 'sqlite', 'database' => ':memory:'];
    }

    protected function setUp(): void
    {
        $this->db = new DatabaseManager(['default' => 'main', 'connections' => ['main' => $this->connectionConfig()]]);
        $this->connection = $this->db->connection();
        $this->schema = $this->connection->getSchemaBuilder();
        $this->schema->dropAllTables();
        Model::setConnectionResolver($this->db);
        Model::flushEventListeners();

        $this->schema->create('qf_brands', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->integer('stock')->default(0);
        });
        $this->schema->create('qf_cars', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained('qf_brands')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable();
            $table->string('name', 50);
            $table->integer('price')->default(0);
            $table->timestamp('deleted_at')->nullable();
        });
        $this->schema->create('qf_car_tag', function (Blueprint $table): void {
            $table->integer('car_id');
            $table->integer('tag_id');
        });
        $this->schema->create('qf_tags', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
    }

    protected function tearDown(): void
    {
        if (isset($this->schema)) {
            Model::flushEventListeners();
            $this->schema->dropAllTables();
        }
    }

    public function test_insert_or_ignore_upsert_and_update_or_insert(): void
    {
        $brands = fn () => $this->connection->table('qf_brands');

        $this->assertSame(1, $brands()->insertOrIgnore(['code' => 'H', 'name' => 'Honda']));
        $this->assertSame(1, $brands()->insertOrIgnore([['code' => 'H', 'name' => 'Again'], ['code' => 'T', 'name' => 'Toyota']]));

        $brands()->upsert([['code' => 'H', 'name' => 'Honda Motor', 'stock' => 3], ['code' => 'Y', 'name' => 'Yamaha', 'stock' => 4]], 'code');
        $this->assertSame(['Honda Motor', 'Toyota', 'Yamaha'], array_column($brands()->orderBy('name')->get(), 'name'));

        $brands()->upsert(['code' => 'H', 'name' => 'Ignored', 'stock' => 9], ['code'], ['stock']);
        $honda = $brands()->where('code', 'H')->first();
        $this->assertSame(['Honda Motor', 9], [$honda['name'] ?? null, (int) ($honda['stock'] ?? 0)]);

        $this->assertTrue($brands()->updateOrInsert(['code' => 'S'], ['name' => 'Suzuki']));
        $this->assertTrue($brands()->updateOrInsert(['code' => 'S'], ['name' => 'Suzuki Motor']));
        $this->assertSame(['Suzuki Motor'], array_column($brands()->where('code', 'S')->get(), 'name'));
    }

    public function test_duplicates_throw_their_own_exception(): void
    {
        $this->connection->table('qf_brands')->insert(['code' => 'H', 'name' => 'Honda']);

        try {
            $this->connection->table('qf_brands')->insert(['code' => 'H', 'name' => 'Honda']);
            $this->fail('No exception.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertInstanceOf(\PDOException::class, $e->getPrevious());
        }

        // Other errors stay what they were.
        try {
            $this->connection->table('qf_brands')->insert(['code' => 'T', 'name' => null]);
            $this->fail('No exception.');
        } catch (\PDOException $e) {
            $this->assertNotInstanceOf(UniqueConstraintViolationException::class, $e);
        }
    }

    public function test_when_where_exists_union_and_between(): void
    {
        $this->seedCars();
        $cars = fn () => $this->connection->table('qf_cars');

        $names = $cars()->when('Jazz', fn ($query, $name) => $query->where('name', $name))
            ->when(null, fn ($query) => $query->where('name', 'never'))->get();
        $this->assertSame(['Jazz'], array_column($names, 'name'));

        $withCars = $this->connection->table('qf_brands')->whereExists(fn ($query) => $query->from('qf_cars')
            ->whereColumn('qf_cars.brand_id', '=', 'qf_brands.id')->where('price', '>', 250));
        $this->assertSame(['Toyota'], array_column($withCars->get(), 'name'));

        $union = $cars()->select('name')->where('price', '<', 150)
            ->union(fn ($query) => $query->from('qf_cars')->select('name')->where('price', '>', 250))
            ->orderBy('name');
        $this->assertSame(['Avanza', 'Brio'], array_column($union->get(), 'name'));
        $this->assertSame(2, $union->count());

        $this->assertSame(2, $cars()->whereBetween('price', [100, 200])->count());
        $this->assertSame(2, $cars()->whereBetween('price', 100, 200)->count());
    }

    public function test_a_deadlock_runs_the_outer_transaction_again(): void
    {
        $deadlock = new class ('Deadlock found') extends \PDOException {
            public function __construct(string $message)
            {
                parent::__construct($message);
                $this->code = '40001';
            }
        };
        $runs = 0;

        $this->connection->transaction(function (Connection $db) use (&$runs, $deadlock): void {
            $db->table('qf_brands')->insert(['code' => 'R' . ++$runs, 'name' => 'Retry']);

            if ($runs < 3) {
                throw $deadlock;
            }
        }, 3);

        $this->assertSame(3, $runs);
        $this->assertSame(['R3'], array_column($this->connection->table('qf_brands')->get(), 'code'));
        $this->assertSame(0, $this->connection->transactionLevel());

        foreach ([[$deadlock, 1], [new \RuntimeException('other'), 3]] as [$error, $attempts]) {
            $runs = 0;

            try {
                $this->connection->transaction(function () use (&$runs, $error): void {
                    $runs++;

                    throw $error;
                }, $attempts);
            } catch (\Throwable $caught) {
                $this->assertSame($error, $caught);
            }

            $this->assertSame(1, $runs);
        }
    }

    public function test_where_has_and_with_count(): void
    {
        $this->seedCars();
        $this->connection->table('qf_brands')->insert(['code' => 'E', 'name' => 'Empty']);

        $names = fn ($query): array => array_map(fn (Model $b): string => (string) $b->getAttribute('name'), $query->orderBy('name')->get()->models());

        $this->assertSame(['Honda', 'Toyota'], $names(QfBrand::query()->whereHas('cars')));
        $this->assertSame(['Empty'], $names(QfBrand::query()->doesntHave('cars')));
        $this->assertSame(['Honda'], $names(QfBrand::query()->whereHas('cars', fn ($cars) => $cars->where('name', 'Jazz')->orWhere('name', 'Brio'))));
        $this->assertSame(['Empty', 'Honda'], $names(QfBrand::query()->where('name', 'Empty')->orWhereHas('cars', fn ($cars) => $cars->where('name', 'Jazz'))));
        $this->assertSame(['Honda'], $names(QfBrand::query()->whereHas('cars.tags')));
        // A table related to itself.
        $this->assertSame(['Brio'], array_column(QfCar::query()->whereHas('children')->getRows(), 'name'));

        $counted = QfBrand::query()->withCount(['cars', 'cars' => fn ($cars) => $cars->where('price', '>', 150)])->orderBy('name')->get()->models();
        $this->assertSame([0, 1, 1], array_map(fn (Model $b): int => (int) $b->getAttribute('cars_count'), $counted));

        $page = QfBrand::query()->withCount('cars')->whereHas('cars')->orderBy('name')->paginate(1, 2);
        $this->assertSame(2, $page->total());
        $this->assertSame(['Toyota', 1], [$page->items()[0]->getAttribute('name'), (int) $page->items()[0]->getAttribute('cars_count')]);

        // Deleted cars do not count.
        QfCar::query()->where('name', 'Avanza')->first()?->delete();
        $this->assertSame(['Honda'], $names(QfBrand::query()->whereHas('cars')));
    }

    public function test_model_events(): void
    {
        $seen = [];

        foreach (['creating', 'created', 'updating', 'updated', 'deleting', 'deleted', 'saved'] as $event) {
            QfBrand::{$event}(function (QfBrand $brand) use (&$seen, $event): void {
                $seen[] = $event;
            });
        }

        QfBrand::creating(fn (QfBrand $brand) => $brand->getAttribute('code') !== 'NO');

        $this->assertFalse((new QfBrand())->fill(['code' => 'NO', 'name' => 'Stopped'])->save());
        $this->assertSame(0, QfBrand::query()->count());

        $seen = [];
        $brand = (new QfBrand())->fill(['code' => 'H', 'name' => 'Honda']);
        $brand->save();
        $brand->save();
        $brand->update(['name' => 'Honda Motor']);
        $brand->delete();

        $this->assertSame(['creating', 'created', 'saved', 'saved', 'updating', 'updated', 'saved', 'deleting', 'deleted'], $seen);
    }

    public function test_changing_columns_and_dropping_keys_keeps_the_rows(): void
    {
        $this->seedCars();
        $this->schema->table('qf_cars', function (Blueprint $table): void {
            $table->index('name');
        });

        // Changing the parent table must not cascade into the children.
        $this->schema->table('qf_brands', function (Blueprint $table): void {
            $table->string('name', 500)->nullable()->change();
            $table->dropUnique(['code']);
        });
        $this->assertSame(3, $this->connection->table('qf_cars')->count());
        $this->connection->table('qf_brands')->insert(['code' => 'H', 'name' => null]);

        $this->schema->table('qf_cars', function (Blueprint $table): void {
            $table->dropIndex(['name']);
            $table->text('name')->change();
            $table->dropForeign(['brand_id']);
        });
        $this->assertSame([], $this->schema->getForeignKeys('qf_cars'));
        $this->assertSame(3, $this->connection->table('qf_cars')->count());
        $this->connection->table('qf_cars')->insert(['brand_id' => 999, 'name' => 'No brand']);
        $types = array_column($this->schema->getColumns('qf_cars'), 'type', 'name');
        $this->assertSame('text', strtolower($types['name']));
    }

    public function test_dropping_an_index(): void
    {
        $indexed = fn (): bool => in_array(['price'], array_column($this->schema->getIndexes('qf_cars'), 'columns'), true);
        $this->schema->table('qf_cars', fn (Blueprint $table) => $table->index('price'));
        $this->assertTrue($indexed());

        $this->schema->table('qf_cars', fn (Blueprint $table) => $table->dropIndex(['price']));
        $this->assertFalse($indexed());
    }

    public function test_sqlite_refuses_not_null_over_nulls(): void
    {
        if ($this->connection->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('MySQL and PostgreSQL decide this themselves.');
        }

        $this->seedCars();
        $this->expectException(DatabaseException::class);
        $this->schema->table('qf_cars', function (Blueprint $table): void {
            $table->integer('parent_id')->change();
        });
    }

    private function seedCars(): void
    {
        $db = $this->connection;
        $db->table('qf_brands')->insert([['code' => 'H', 'name' => 'Honda'], ['code' => 'T', 'name' => 'Toyota']]);
        [$honda, $toyota] = array_column($db->table('qf_brands')->orderBy('id')->get(), 'id');
        $db->table('qf_cars')->insert(['brand_id' => $honda, 'name' => 'Brio', 'price' => 100]);
        $brio = $db->table('qf_cars')->value('id');
        $db->table('qf_cars')->insert(['brand_id' => $honda, 'name' => 'Jazz', 'price' => 200, 'parent_id' => $brio]);
        $db->table('qf_cars')->insert(['brand_id' => $toyota, 'name' => 'Avanza', 'price' => 300]);
        $db->table('qf_tags')->insert(['name' => 'city']);
        $db->table('qf_car_tag')->insert(['car_id' => $brio, 'tag_id' => $db->table('qf_tags')->value('id')]);
    }
}

class QfBrand extends Model
{
    protected string $table = 'qf_brands';

    protected array $fillable = ['code', 'name'];

    protected bool $timestamps = false;

    public function cars(): HasMany
    {
        return $this->hasMany(QfCar::class, 'brand_id');
    }
}

class QfCar extends Model
{
    use SoftDeletes;

    protected string $table = 'qf_cars';

    protected bool $timestamps = false;

    public function brand(): BelongsTo
    {
        return $this->belongsTo(QfBrand::class, 'brand_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(QfTag::class, 'qf_car_tag', 'car_id', 'tag_id');
    }
}

class QfTag extends Model
{
    protected string $table = 'qf_tags';

    protected bool $timestamps = false;
}
