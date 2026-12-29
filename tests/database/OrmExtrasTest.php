<?php

declare(strict_types=1);

namespace Exora\Tests\Database;

use Exora\Database\Connection;
use Exora\Database\DatabaseManager;
use Exora\Database\Orm\Model;
use Exora\Database\Orm\ModelQuery;
use Exora\Database\Orm\Relations\HasMany;
use Exora\Database\Orm\Relations\HasManyThrough;
use Exora\Database\Orm\Relations\HasOneThrough;
use Exora\Database\Orm\Relations\MorphMany;
use Exora\Database\Orm\Relations\MorphTo;
use Exora\Database\Schema\Blueprint;
use Exora\Database\Schema\Builder as Schema;
use PHPUnit\Framework\TestCase;

/**
 * Scopes, first-or-create, polymorphic and "through" relations, raw and date
 * clauses, collections, and page links. MySQL and PostgreSQL run these too.
 */
class OrmExtrasTest extends TestCase
{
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
        $db = new DatabaseManager(['default' => 'main', 'connections' => ['main' => $this->connectionConfig()]]);
        $this->connection = $db->connection();
        $this->schema = $this->connection->getSchemaBuilder();
        $this->schema->dropAllTables();
        Model::setConnectionResolver($db);
        Model::flushEventListeners();
        Model::morphMap(['branch' => XBranch::class]);

        $this->schema->create('x_branches', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        $this->schema->create('x_cars', function (Blueprint $table): void {
            $table->id();
            $table->integer('branch_id');
            $table->string('name', 50)->unique();
            $table->integer('price')->default(0);
            $table->integer('views')->default(0);
            $table->date('bought')->nullable();
            $table->timestamps();
        });
        $this->schema->create('x_sales', function (Blueprint $table): void {
            $table->id();
            $table->integer('car_id');
            $table->integer('total');
        });
        $this->schema->create('x_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('noteable_type', 100);
            $table->integer('noteable_id');
            $table->string('body');
        });

        $this->connection->table('x_branches')->insert([['name' => 'North'], ['name' => 'South']]);
        [$north, $south] = array_column($this->connection->table('x_branches')->orderBy('id')->get(), 'id');

        foreach ([[$north, 'Brio', 100, '2025-12-31'], [$north, 'Jazz', 200, '2026-01-15'], [$south, 'Avanza', 300, '2026-02-01']] as [$branch, $name, $price, $bought]) {
            XCar::create(['branch_id' => $branch, 'name' => $name, 'price' => $price, 'bought' => $bought]);
        }

        $ids = XCar::query()->orderBy('id')->get()->pluck('id');
        $this->connection->table('x_sales')->insert([['car_id' => $ids[0], 'total' => 90], ['car_id' => $ids[1], 'total' => 180]]);
        $this->connection->table('x_notes')->insert([
            ['noteable_type' => 'branch', 'noteable_id' => $north, 'body' => 'busy'],
            ['noteable_type' => XCar::class, 'noteable_id' => $ids[0], 'body' => 'clean'],
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->schema)) {
            $this->schema->dropAllTables();
        }
    }

    public function test_scopes_and_first_or_create(): void
    {
        $this->assertSame(['Brio'], XCar::cheap(150)->get()->pluck('name'));
        $this->assertSame(['Brio'], XCar::query()->where('views', 0)->__call('cheap', [150])->get()->pluck('name'));

        $this->assertSame(100, (int) XCar::firstOrCreate(['name' => 'Brio'], ['price' => 1, 'branch_id' => 1])->getAttribute('price'));
        $new = XCar::firstOrCreate(['name' => 'Ertiga'], ['price' => 250, 'branch_id' => 1]);
        $this->assertTrue($new->exists());
        XCar::updateOrCreate(['name' => 'Ertiga'], ['price' => 260]);
        $this->assertSame(260, (int) XCar::query()->where('name', 'Ertiga')->getQuery()->value('price'));
        $this->assertFalse(XCar::firstOrNew(['name' => 'Xenia'])->exists());

        $this->expectException(\BadMethodCallException::class);
        $this->expectExceptionMessage(XCar::class . '::nothing()');
        XCar::query()->__call('nothing', []);
    }

    public function test_model_helpers(): void
    {
        $car = XCar::query()->where('name', 'Brio')->first();
        $this->assertInstanceOf(XCar::class, $car);

        $car->increment('views', 3);
        $car->decrement('views');
        $this->assertSame([2, 2], [(int) $car->getAttribute('views'), (int) $car->fresh()?->getAttribute('views')]);
        $this->assertFalse($car->isDirty('views'));

        $car->update(['price' => 110]);
        $this->assertTrue($car->wasChanged('price'));
        $this->assertFalse($car->wasChanged('name'));

        $copy = $car->replicate(['name']);
        $this->assertNull($copy->getAttribute('id'));
        $this->assertSame(110, (int) $copy->getAttribute('price'));

        $this->assertFalse($car->relationLoaded('notes'));
        $this->assertTrue($car->loadMissing('notes')->relationLoaded('notes'));
    }

    public function test_polymorphic_relations(): void
    {
        $north = XBranch::query()->where('name', 'North')->first();
        $this->assertSame(['busy'], $north?->getAttribute('notes')->pluck('body'));
        $this->assertSame(['Brio'], XCar::query()->whereHas('notes')->get()->pluck('name'));

        $counts = XBranch::query()->withCount('notes')->orderBy('id')->get()->pluck('notes_count');
        $this->assertSame([1, 0], array_map('intval', $counts));

        $owners = XNote::query()->with('noteable')->orderBy('id')->get()->pluck('noteable');
        $this->assertSame([XBranch::class, XCar::class], array_map('get_class', $owners));
        $this->assertSame('North', XNote::query()->orderBy('id')->first()?->getAttribute('noteable')->getAttribute('name'));
    }

    public function test_through_relations(): void
    {
        $branches = XBranch::query()->with('sales', 'firstSale')->orderBy('id')->get()->models();
        $this->assertSame([90, 180], array_map('intval', $branches[0]->getAttribute('sales')->sortBy('total')->pluck('total')));
        $this->assertSame(0, $branches[1]->getAttribute('sales')->count());
        $this->assertNull($branches[1]->getAttribute('firstSale'));
        $this->assertArrayNotHasKey('__through', $branches[0]->getAttribute('sales')->first()->toArray());

        $this->assertSame(['North'], XBranch::query()->whereHas('sales')->get()->pluck('name'));
        $this->assertSame(2, XBranch::query()->where('name', 'North')->first()?->getAttribute('sales')->count());
    }

    public function test_raw_date_and_subquery_clauses(): void
    {
        $names = fn ($query): array => array_column($query->get(), 'name');
        $cars = fn () => $this->connection->table('x_cars')->select('name');

        $this->assertSame(['Brio'], $names($cars()->whereDate('bought', '2025-12-31')));
        $this->assertSame(['Jazz'], $names($cars()->whereYear('bought', 2026)->whereMonth('bought', 1)));
        $this->assertSame(['Avanza'], $names($cars()->whereDate('bought', '>', '2026-01-15')));
        $this->assertSame(['Jazz', 'Avanza', 'Brio'], $names($cars()->orderByRaw('case when price = ? then 0 when price = ? then 1 else 2 end', [200, 300])));

        $grouped = $this->connection->table('x_cars')->select('branch_id')->groupBy('branch_id')->havingRaw('sum(price) > ?', [299])->orderBy('branch_id')->get();
        $this->assertCount(2, $grouped);

        $with = $this->connection->table('x_cars')->select('name')
            ->selectSub(fn ($sale) => $sale->from('x_sales')->selectRaw('count(*)')->whereColumn('x_sales.car_id', '=', 'x_cars.id'), 'sold')
            ->where('price', '<', 150)->get();
        $this->assertSame(1, (int) ($with[0]['sold'] ?? 0));

        $outer = $this->connection->table('x_cars')->fromSub(fn ($sub) => $sub->from('x_cars')->select('price')->where('price', '>', 100), 'expensive')
            ->where('price', '<', 300);
        $this->assertSame(1, $outer->count());
        $this->assertSame([200], array_map('intval', array_column($outer->get(), 'price')));
    }

    public function test_collections_and_page_links(): void
    {
        $cars = XCar::query()->orderBy('id')->get();

        $this->assertSame(600, $cars->sum('price'));
        $this->assertSame(200, $cars->avg('price'));
        $this->assertSame(['Jazz', 'Avanza'], $cars->where('price', '>', 100)->pluck('name'));
        $this->assertSame(['Avanza', 'Jazz', 'Brio'], $cars->sortByDesc('price')->pluck('name'));
        $this->assertSame([2, 1], array_values($cars->groupBy('branch_id')->map(fn ($group) => count($group))->all()));
        $this->assertSame('Brio, Jazz', $cars->take(2)->implode(', ', 'name'));

        $html = (string) XCar::query()->paginate(1, 2)->links();
        $this->assertStringContainsString('aria-current="page">2<', $html);
        $this->assertStringContainsString('rel="next"', $html);
        $this->assertSame('', (string) XCar::query()->paginate(10, 1)->links());
    }
}

class XBranch extends Model
{
    protected string $table = 'x_branches';

    protected bool $timestamps = false;

    public function notes(): MorphMany
    {
        return $this->morphMany(XNote::class, 'noteable');
    }

    public function sales(): HasManyThrough
    {
        return $this->hasManyThrough(XSale::class, XCar::class, 'branch_id', 'car_id');
    }

    public function firstSale(): HasOneThrough
    {
        return $this->hasOneThrough(XSale::class, XCar::class, 'branch_id', 'car_id');
    }
}

/**
 * @method static ModelQuery cheap(int $below)
 */
class XCar extends Model
{
    protected string $table = 'x_cars';

    protected array $fillable = ['branch_id', 'name', 'price', 'bought'];

    public function scopeCheap(ModelQuery $query, int $below): void
    {
        $query->where('price', '<', $below);
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(XNote::class, 'noteable');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(XSale::class, 'car_id');
    }
}

class XSale extends Model
{
    protected string $table = 'x_sales';

    protected bool $timestamps = false;
}

class XNote extends Model
{
    protected string $table = 'x_notes';

    protected bool $timestamps = false;

    public function noteable(): MorphTo
    {
        return $this->morphTo('noteable');
    }
}
