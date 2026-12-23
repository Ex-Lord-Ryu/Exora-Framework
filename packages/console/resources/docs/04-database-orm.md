# Database dan ORM

## Konfigurasi

`config/database.php` mendukung driver `sqlite` dan `mysql` (MariaDB kompatibel). Query memakai prepared statement; nama kolom dari input user wajib di-whitelist.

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
- Whitelist kolom: `->allowColumns(['name', 'email'])`; identifier mentah ditolak (gunakan `DB::raw()` atau `Expression` secara eksplisit).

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
- `cursor()`, `chunk()`, `paginate()` mengembalikan `ModelCollection` / `Paginator`.
