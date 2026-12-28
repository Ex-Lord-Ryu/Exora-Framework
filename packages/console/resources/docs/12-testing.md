# Testing dan Kualitas

## PHPUnit

- Unit test per paket; test HTTP seperti `$kernel->handle(Request::create('/', 'GET'))`.
- Database test memakai SQLite in-memory. Test lintas database framework juga menjalankan MySQL dan PostgreSQL bila `EXORA_TEST_MYSQL` / `EXORA_TEST_PGSQL` berisi konfigurasi koneksi (JSON) ke database kosong yang boleh dihapus isinya.
- Jalankan: `composer test`.

## Static analysis dan format

- PHPStan level 8: `composer analyse`.
- Format PSR-12: `composer cs:check` / `composer cs:fix`.

## CI

GitHub Actions menjalankan test, PHPStan, dan cs:check untuk PHP 8.3–8.4, plus typecheck, test, dan build untuk paket JavaScript.

## Benchmark

```
php benchmark/run.php 200
```

Target awal (diukur pada mesin yang sama dengan OPcache aktif):

| Ukuran | Target |
| --- | --- |
| Memori halaman "hello world" | Di bawah 2 MB |
| Waktu boot framework | Di bawah 5 ms |
| Dependensi runtime inti | Hanya paket interface PSR |
| Proyek baru sampai halaman pertama | Di bawah 5 menit |

## Di aplikasi

`Tests\TestCase` bawaan aplikasi baru:

```php
$this->actingAs($user)->get('/dashboard');
$this->get('/cars', ['Referer' => '/']);
$this->post('/import', [], [], ['sheet' => $this->file('cars.csv', "a,b\n1,2")]);
$this->json('POST', '/api/cars', ['name' => 'Brio'], ['Authorization' => 'Bearer ' . $token]);
$this->put('/cars/1', [...]);  $this->patch(...);  $this->delete('/cars/1');
$this->assertSessionHasErrors('name');  $this->assertSessionHasNoErrors();
```

Proyek lama: salin `tests/TestCase.php` dari proyek baru.

## Membuat test

```bash
php exora make:test Post           # tests/Feature/PostTest.php, dengan aplikasi
php exora make:test Price --unit   # tests/Unit/PriceTest.php, tanpa aplikasi
```
