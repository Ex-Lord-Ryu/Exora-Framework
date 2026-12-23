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

## Logging

- PSR-3 logger: channel `file` (harian di `storage/logs/exora-YYYY-MM-DD.log`), `stderr`, `null`.
- Helper `logger()->info('...', ['key' => 'value'])`.

## Helper global

`app()`, `env()`, `config()`, `value()`, `collect()`, `event()`, `logger()`, `request()`, `db()`.
