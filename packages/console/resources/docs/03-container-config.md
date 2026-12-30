# Container dan Config

## Container

```php
$app->bind(ServiceInterface::class, ServiceImpl::class);
$app->singleton(CacheManager::class, fn () => new CacheManager(...));
$app->scoped(RequestContext::class);        // di-reset lewat forgetScopedInstances()
$app->instance('config', $config);
$app->make(ServiceInterface::class);
$app->call([Controller::class, 'show'], ['id' => 5]);
```

- Auto-wiring constructor lewat Reflection, dengan deteksi dependency melingkar (`CircularDependencyException`).
- Class/interface yang tidak bisa dibuat menghasilkan `BindingResolutionException` dengan pesan jelas.

## Service Provider

```php
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton('my.service', fn () => new MyService());
    }

    public function boot(): void
    {
        // boleh memakai service lain
    }
}
```

Daftarkan di `bootstrap/app.php` bersama provider bawaan, lalu `$app->bootstrap()`:

```php
$app->registerProviders([...\Exora\Core\DefaultProviders::all(), AppServiceProvider::class]);
```

Command bawaan didaftarkan oleh `Exora\Console\Kernel` di file `exora`; command milik proyek diberikan lewat `console([new SyncCommand()])`.

## Config dan Env

- `.env` dibaca sekali; `env()` hanya dipakai di folder `config/`.
- `config('app.name')`, `config('database.connections.sqlite.database')` dengan notasi titik.
- `php exora config:cache` menggabungkan semua config ke `bootstrap/cache/config.php`.

### Variabel `.env` lain

`config/` juga membaca variabel berikut. Kosong berarti nilai bawaan.

| Variabel | Bawaan | Untuk |
| --- | --- | --- |
| `APP_NAME` | `Exora` | nama aplikasi |
| `DB_CHARSET` / `DB_SOCKET` | `utf8mb4` / kosong | MySQL |
| `DB_SSLMODE` | kosong | PostgreSQL |
| `SESSION_LIFETIME` | `120` | menit |
| `REDIS_PORT` / `REDIS_DB` / `REDIS_USERNAME` | `6379` / `0` / kosong | Redis |
| `LOG_CHANNEL` / `LOG_LEVEL` | `file` / `debug` | log |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | `hello@example.com` / kosong | pengirim email |
| `AI_MODEL` | kosong | model bila `ANTHROPIC_MODEL` / `OPENAI_MODEL` kosong |
| `OPENAI_MODEL` | `gpt-4o-mini` | model OpenAI |
| `RESET_RESPONSE_SECONDS` | `2` | lama jawaban "lupa password", agar email terdaftar tidak tertebak |
| `RATE_LIMIT_PATH` | `storage/rate-limits` | hitungan pembatas request |

## Logging

- PSR-3 logger: channel `file` (harian di `storage/logs/exora-YYYY-MM-DD.log`), `stderr`, `null`.
- Helper `logger()->info('...', ['key' => 'value'])`.

## Bantuan umum

- `Exora\Core\Support\Str`: `studly`, `camel`, `snake`, `kebab`, `plural`,
  `singular`, `random`.
- `Exora\Core\Support\Arr`: `get`, `set`, `has`, `forget`, `only`, `except`
  dengan notasi titik untuk `get`, `set`, dan `has`.
- `collect([...])` membuat `Exora\Core\Support\Collection`.
- `optional($value)->name` tidak error saat `$value` null.
- `encrypt($value)` / `decrypt($payload)` memakai `APP_KEY`
  (`Exora\Core\Crypto\Encrypter`).

## Helper global

`app()`, `env()`, `config()`, `value()`, `collect()`, `event()`, `logger()`, `request()`, `db()`.
