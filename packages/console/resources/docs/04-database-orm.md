# Database dan ORM

## Konfigurasi

`config/database.php` mendukung driver `sqlite`, `mysql` (MariaDB kompatibel), dan `pgsql` (PostgreSQL). Query memakai prepared statement; nama kolom dari input user wajib di-whitelist.

## Query Builder

```php
DB::table('orders')
    ->where('status', 'paid')
    ->whereIn('user_id', [1, 2])
    ->orderByDesc('created_at')
    ->paginate(20);

DB::table('users')->insert(['name' => 'Alice', 'email' => 'a@test.test']);
DB::table('users')->where('id', 1)->update(['name' => 'Alicia']);
DB::table('users')->where('id', 1)->delete();
DB::table('posts')->where('user_id', 1)->increment('views');
DB::table('users')->where('name', 'like', '%a%')->cursor();
DB::table('users')->chunk(100, fn ($rows) => true);
```

- Agregat: `count`, `sum`, `avg`, `min`, `max`, `exists`.
- Transaksi: `DB::transaction(fn (Connection $db) => ...)` dengan savepoint bersarang.
- Data ganda melempar `Exora\Database\UniqueConstraintViolationException`
  (turunan `PDOException`).
- Deadlock: `DB::transaction($callback, attempts: 3)` mengulang seluruh
  callback. Jangan kirim email atau memanggil API di dalamnya. Hanya transaksi
  terluar yang diulang.
- Koneksi yang diputus server (worker yang lama diam) disambung lagi otomatis.
  Di dalam transaksi errornya diteruskan, dan pengaturan `set session` hilang.
- PostgreSQL membatalkan seluruh transaksi setelah satu query gagal, walau
  errornya ditangkap: `commit` lalu melempar error. Untuk mencoba-coba, bungkus
  query itu dalam `DB::transaction()` tersendiri.
- Upsert: `upsert($rows, 'code', ['stock'])`, `insertOrIgnore($rows)`,
  `updateOrInsert($cocok, $nilai)`. Di MySQL, `insertOrIgnore` juga meloloskan
  kesalahan lain seperti teks yang dipotong.
- Kondisi: `when($q, fn ($query, $q) => ...)`, `whereExists(fn ($sub) => ...)`,
  `whereBetween('price', [1, 9])`, `union()` / `unionAll()`.
- Whitelist kolom: `->allowColumns(['name', 'email'])`; identifier mentah ditolak (gunakan `DB::raw()` atau `Expression` secara eksplisit).

`selectRaw()` hanya memilih yang ditulis. Untuk semua kolom ditambah hitungan:
`select('*')->selectRaw('price * qty as total')`.

`lockForUpdate()` juga berlaku pada `sum()`, `count()`, dan agregat lain di
MySQL. PostgreSQL tidak bisa mengunci sambil menghitung dan melempar error: ambil
barisnya dengan `get()` dulu.

Method Query Builder lain:

- Gabung: `leftJoin`, `rightJoin` (argumen seperti `join`).
- Kondisi: `orWhere`, `whereNotIn`, `orWhereIn`, `whereNull`, `whereNotNull`,
  `whereContains('name', $teks)` (mengandung teks; `%` dan `_` dari input
  dianggap huruf biasa), `whereRaw('price > ?', [$batas])`,
  `having('total', '>', 10)`.
- Urutan: `latest()` / `oldest()` (bawaan kolom `created_at`), `reorder()`
  membuang urutan sebelumnya, `forPage(2, 15)`.
- Lain: `insertGetId([...])`, `truncate()`, `toSql()` untuk memeriksa query.

## Schema dan Migration

```php
use Exora\Database\Schema;
use Exora\Database\Schema\Blueprint;

Schema::create('products', function (Blueprint $table): void {
    $table->id();
    $table->string('name');
    $table->decimal('price', 10, 2)->default(0);
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->timestamps();
});
```

Migration adalah file di `database/migrations/` yang mengembalikan anonymous class turunan `Exora\Database\Migrations\Migration` dengan `up()` dan `down()`.

Di MySQL dan PostgreSQL, hanya satu `migrate`/`migrate:rollback` berjalan pada
satu waktu; deploy lain menunggu sampai 60 detik. Lewat PgBouncer mode
`transaction`, lock ini tidak berlaku.

Mengubah tabel yang sudah berisi data:

```php
Schema::table('products', function (Blueprint $table): void {
    $table->dropIndex(['name']);            // juga dropUnique, dropForeign(['user_id'])
    $table->string('name', 500)->nullable()->change();
});
```

`change()` mendefinisikan ulang kolom: tulis semua sifatnya, termasuk
`nullable()` dan `default()`. Index dan foreign key yang ada tetap. Di SQLite,
kolom primary key tidak bisa diubah.

Tipe kolom lain: `bigInteger`, `unsignedInteger`, `unsignedBigInteger`,
`double`, `time`, `mediumText`. Di `Schema::table()`: `dropColumn('a', 'b')`
dan `renameColumn('lama', 'baru')`. Pada `Schema`: `rename('lama', 'baru')`,
`hasTable('t')`, `hasColumn('t', 'c')`. `primary()` pada tabel yang sudah ada
berlaku di MySQL dan PostgreSQL; SQLite menolaknya.

## Model

```php
class Product extends Model
{
    protected string $table = 'products';
    protected array $fillable = ['name', 'price'];
    protected array $casts = ['price' => 'float', 'meta' => 'array'];
}
```

- `Product::create([...])`, `Product::find(1)`, `findOrFail`, `Product::query()->where(...)->get()`.
- `$product->update([...])`, `$product->save()` (hanya meng-update kolom yang berubah), `$product->delete()`.
- Mass assignment dilindungi `$fillable` (`MassAssignmentException`); gunakan `forceFill()` bila perlu.
- Soft delete: `use SoftDeletes;` + kolom `deleted_at`.
- Relasi: `hasOne`, `hasMany`, `belongsTo`, `belongsToMany` (`attach`, `detach`, `sync`).
- Eager loading: `Product::query()->with('user')->get()`; nested `with('posts.user')`.
- Relasi yang diakses pada koleksi dimuat sekaligus untuk seluruh koleksi (anti N+1). Strict mode: `Model::preventLazyLoading()` atau `database.strict_mode = true`.
- Menyaring lewat relasi: `whereHas('cars', fn ($cars) => $cars->where('sold', 0))`,
  `orWhereHas`, `doesntHave('cars')`, bertingkat `whereHas('cars.tags')`.
- Menghitung tanpa memuat: `withCount('cars')` mengisi `cars_count`.
- Event: `saving`, `saved`, `creating`, `created`, `updating`, `updated`,
  `deleting`, `deleted`. Daftarkan di service provider, misal
  `Sale::created(fn (Sale $sale) => ...)` atau `Sale::observe(SaleObserver::class)`.
  Listener `-ing` yang mengembalikan `false` membatalkan. Perubahan lewat query
  (`where()->update()`) tidak memicu event.
- `paginate()` mengembalikan `Paginator`; `cursor()` mengembalikan `Generator`; `chunk(100, fn (ModelCollection $rows) => ...)` mengembalikan `bool` (`false` bila callback menghentikannya).

Bantuan lain: `Product::findMany([1, 2])`, `firstOrFail()`, `isDirty('price')`,
`getDirty()` (perubahan yang belum disimpan), `wasRecentlyCreated()`. Dengan
`SoftDeletes`: `Product::withTrashed()`, `Product::onlyTrashed()`, `trashed()`,
`restore()`, dan `forceDelete()` untuk menghapus sungguhan.

## Perbedaan PostgreSQL

- `where(..., 'like', ...)` tidak membedakan huruf besar dan kecil, sama seperti di SQLite dan MySQL.
- `boolean()` disimpan sebagai `smallint` (0/1), `json()` sebagai `jsonb`.
- Mengisi `id` secara manual tidak memajukan sequence; setelah seeder dengan id tetap, atur ulang dengan `setval`.
- Membandingkan kolom angka dengan teks (`Model::find('abc')`) menimbulkan error, bukan hasil kosong. Batasi parameter route dengan `->where('id', '[0-9]+')`.

## Factory

```bash
php exora make:factory Post    # database/factories/PostFactory.php
```

```php
PostFactory::new()->make();                        // tidak disimpan
PostFactory::new()->create(['title' => 'Halo']);
PostFactory::new()->state(['user_id' => 1])->createMany(20);
```

`definition()` mengisi nilai contoh dengan `name()`, `email()`, `word()`,
`sentence()`, `number()`, dan `pick()`. Proyek yang dibuat sebelum 1.4 perlu
menambahkan `"Database\\Factories\\": "database/factories/"` ke `autoload.psr-4`
di `composer.json`, lalu `composer dump-autoload`.

## Scope, cari-atau-buat, dan bantuan model

```php
class Car extends Model
{
    public function scopeCheap(ModelQuery $query, int $below): void
    {
        $query->where('price', '<', $below);
    }
}

Car::cheap(150000000)->get();
Car::firstOrCreate(['plate' => 'AB 1'], ['price' => 1]);   // juga firstOrNew, updateOrCreate
$car->increment('views');                                  // juga decrement, aman bila bersamaan
$car->touch();
$copy = $car->replicate(['plate']);
$car->wasChanged('price');                                 // juga getChanges()
$car->loadMissing('branch');
```

## Query tambahan

`whereDate`, `whereMonth`, `whereYear`, `orderByRaw`, `havingRaw`, `selectSub`,
`fromSub`, dan `whereColumn('paid', 'total')` (dua argumen berarti sama dengan).
Method `*Raw` memakai teks SQL apa adanya: nilai dari input masukkan lewat
binding, jangan disambung ke teksnya.

## Primary key

`save()` dan `delete()` selalu mengenai baris tempat model itu dimuat. Mengubah
key auto-increment diabaikan saat `save()`; natural key (`$incrementing = false`)
bisa diganti, dan ditolak database bila sudah dipakai.

## Method relasi

Relasi adalah method `public` tanpa parameter wajib. Beri return type turunan
`Relation` (`BelongsTo`, `HasMany`, dan seterusnya): method dengan return type
lain, serta method milik `Model` dan `SoftDeletes`, tidak pernah dipanggil lewat
properti, `with()`, atau `whereHas()`. Method tanpa return type masih dipanggil,
jadi jangan biarkan method aksi (mis. `archive()`) tanpa `: void` atau `: bool`.

## Relasi polimorfik dan "through"

```php
// notes: noteable_type, noteable_id
public function notes(): MorphMany { return $this->morphMany(Note::class, 'noteable'); }   // juga morphOne
public function noteable(): MorphTo { return $this->morphTo('noteable'); }                 // di Note

// cabang -> mobil -> penjualan
public function sales(): HasManyThrough { return $this->hasManyThrough(Sale::class, Car::class); }  // juga hasOneThrough
```

Secara bawaan `*_type` berisi nama class. `Model::morphMap(['car' => Car::class])`
di service provider menyimpan nama pendek, sehingga class bisa dipindah tanpa
mengubah data. `whereHas` dan `withCount` tidak bisa dipakai pada `morphTo`.

## Koleksi

Hasil `get()` pada model: `pluck`, `where`, `sortBy`, `sortByDesc`, `groupBy`,
`keyBy`, `sum`, `avg`, `min`, `max`, `unique`, `take`, `skip`, `chunk`, `first`,
`last`, `reduce`, `implode`, `map`, `filter`, `toArray`. `DB::table(...)->get()`
menghasilkan array biasa; bungkus dengan `collect()` bila perlu.

## Tautan halaman

`{!! $cars->links() !!}` menulis Sebelumnya, nomor halaman, dan Berikutnya, dan
membawa serta query string (pencarian, urutan).
