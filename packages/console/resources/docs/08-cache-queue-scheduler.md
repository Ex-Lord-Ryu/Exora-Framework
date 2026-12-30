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

Juga: `forever($key, $value)`, `has($key)`, `missing($key)`.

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
- Transaksi database yang belum ditutup saat `handle()` selesai atau gagal
  di-rollback oleh worker dan dicatat di log. Pakai `DB::transaction()`.
- Job gagal di-retry dengan backoff sampai `$tries`, lalu pindah ke `failed_jobs`.
- Job yang ditinggalkan worker mati diambil lagi setelah `retry_after` detik (`config/queue.php`, default 90). Nilainya harus lebih lama dari job terlama, kalau tidak job bisa jalan dua kali.
- Dispatch di dalam transaksi: pasang `public bool $afterCommit = true;` pada
  job supaya baru dikirim setelah commit (koneksi default), dan batal bila
  rollback. Tanpa itu, worker Redis bisa berjalan sebelum datanya ada.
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

Frekuensi: `everyMinute`, `everyTwoMinutes`, `everyFiveMinutes`,
`everyTenMinutes`, `everyFifteenMinutes`, `everyThirtyMinutes`, `hourly`,
`hourlyAt(15)`, `daily`, `dailyAt('03:00')`, `weekly`, `monthly`, `yearly`.

`withoutOverlapping()` melewati jadwal selama yang sebelumnya masih berjalan.
Lock-nya kedaluwarsa setelah 60 menit supaya tugas yang mati tidak terkunci
selamanya; untuk tugas yang lebih lama, `withoutOverlapping(180)`.
`runInBackground()` tidak berpengaruh: tugas berjalan bergantian.

Satu entri cron menjalankan `php exora schedule:run` tiap menit. `php exora schedule:list` menampilkan jadwal.

## Redis

Cache, antrean, dan session bisa disimpan di Redis, misalnya saat aplikasi
berjalan di lebih dari satu server. Tidak perlu ekstensi PHP atau paket
tambahan; yang perlu hanya server Redis 5 atau lebih baru.

```
CACHE_DRIVER=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=
REDIS_PREFIX=toko:
```

Ketiganya bisa dipakai sendiri-sendiri. `php exora doctor` memeriksa
sambungannya.

- Beri `REDIS_PREFIX` yang berbeda untuk tiap aplikasi di server yang sama.
- `cache()->flush()` hanya menghapus cache aplikasi ini, bukan session atau antrean.
- Antrean di Redis hanya seaman servernya: **nyalakan persistence** (AOF), dan
  jangan memakai `maxmemory-policy` yang membuang kunci, kalau tidak job bisa hilang.
- Server di komputer lain harus memakai password dan jaringan tertutup; untuk
  TLS tulis `REDIS_HOST=tls://alamat`.
- Batas percobaan login tetap disimpan di file, per server.

Perintah lain lewat `redis()`:

```php
redis()->command('INCR', 'pengunjung');
redis()->script("return redis.call('GET', KEYS[1])", ['pengunjung']);
```

`redis()->command()` tidak menambahkan prefix.

**Proyek yang dibuat sebelum 1.4** tidak punya `config/redis.php` dan pilihan
`redis` di `config/cache.php`, `queue.php`, dan `session.php`: salin dari
skeleton 1.4.

## Menjaga worker tetap hidup

`queue:work` berhenti saat antrean kosong. Dengan `--sleep=3` ia menunggu terus;
pakai itu di bawah pengawas proses. `--tries=3` mengatur jumlah percobaan,
`--memory=256` (MB) membuat worker berhenti agar dimulai ulang. Setelah deploy
jalankan `php exora queue:restart`, karena worker masih memegang kode lama.

Linux, Supervisor (`/etc/supervisor/conf.d/exora.conf`):

```
[program:exora-worker]
command=php /var/www/app/exora queue:work --sleep=3 --memory=256
autostart=true
autorestart=true
user=www-data
```

Linux, systemd (`/etc/systemd/system/exora-worker.service`, lalu
`systemctl enable --now exora-worker`):

```
[Service]
User=www-data
ExecStart=/usr/bin/php /var/www/app/exora queue:work --sleep=3 --memory=256
Restart=always

[Install]
WantedBy=multi-user.target
```

Windows, Task Scheduler: jalankan setiap menit tanpa `--sleep` (worker selesai
saat antrean kosong):

```
schtasks /create /tn "Exora worker" /sc minute /tr "C:\php\php.exe C:\app\exora queue:work"
```

Batas waktu job (`timeout`) menghentikan job yang sedang berjalan. Di Linux dan
macOS lewat `pcntl`. Di Windows, job yang punya batas waktu dijalankan di proses
PHP terpisah (`queue:run-job`) supaya bisa dimatikan; akibatnya ada tambahan
waktu sedikit per job, dan perubahan pada properti job di dalam `handle()` tidak
terlihat oleh `failed()`. `queue:work --in-process` mematikan cara ini, dan
`timeout = 0` berarti tanpa batas.
