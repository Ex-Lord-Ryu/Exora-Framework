# Cache, Queue, Scheduler

## Cache

```php
cache()->put('key', 'value', 60);
cache('key');
cache()->remember('users', 300, fn () => DB::table('users')->get());
cache()->rememberForever('key', fn () => ...);
cache()->increment('hits');
cache()->forget('key');
cache()->flush();
```

- Driver `file` (`storage/cache`) dan `array`.
- TTL menerima detik, `DateInterval`, `DateTimeInterface`, atau `null` (selamanya).
- `cache()->flexible($key, $ttl, $callback)` memakai lock agar tidak stampede.

## Queue

```php
class SendWelcomeEmailJob extends Job
{
    public int $tries = 3;
    public int $backoff = 5;
    public function __construct(public string $email) {}
    public function handle(): void { /* ... */ }
    public function failed(?\Throwable $e): void { /* ... */ }
}

dispatch(new SendWelcomeEmailJob('a@test.test'));
```

- Driver `sync` (langsung dijalankan) dan `database` (tabel `jobs`, `failed_jobs`).
- Tabel dibuat oleh migration `create_jobs_table` dari skeleton; jalankan `php exora migrate`.
- Worker: `php exora queue:work [--queue=default] [--once] [--max-jobs=N]`.
- Job gagal di-retry dengan backoff sampai `$tries`, lalu pindah ke `failed_jobs`.
- Job yang ditinggalkan worker mati diambil lagi setelah `retry_after` detik (`config/queue.php`, default 90). Nilainya harus lebih lama dari job terlama, kalau tidak job bisa jalan dua kali.
- `php exora queue:failed`, `php exora queue:retry <id|all>`, `php exora queue:flush`.

## Scheduler

`routes/console.php`:

```php
use Exora\Scheduler\Schedule;

return function (Schedule $schedule): void {
    $schedule->call(fn () => cache()->forget('old'))->dailyAt('03:00')->name('cleanup');
    $schedule->job(SendWelcomeEmailJob::class)->hourly();
    $schedule->command('echo hello')->everyFiveMinutes()->withoutOverlapping();
};
```

Satu entri cron menjalankan `php exora schedule:run` tiap menit. `php exora schedule:list` menampilkan jadwal.
