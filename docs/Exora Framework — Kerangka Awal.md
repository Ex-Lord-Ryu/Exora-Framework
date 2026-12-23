# Exora Framework — Kerangka Awal

Acuan awal pembuatan framework · Versi 0.1 (draf) · 22 Desember 2026

## 1. Visi dan Prinsip

Exora adalah framework PHP + JavaScript dengan rasa API seperti Laravel (acuan sampai Laravel 12), tetapi lebih ringan dan siap untuk aplikasi berbasis AI. Pengguna pertamanya adalah pembuatnya sendiri, jadi fitur dibuat hanya kalau benar-benar dipakai.

- **Ringan.** Inti hanya bergantung pada PHP, Composer, dan interface PSR.
- **Familiar.** Route, Controller, Model, Migration, dan Validation terasa seperti Laravel.
- **Modular.** Di luar inti, semua fitur adalah paket terpisah.
- **Eksplisit.** Sedikit “magic”, mudah ditelusuri saat debugging, ramah IDE.
- **AI-ready.** AI SDK adalah modul resmi, tetapi opsional.

Batasan versi 1: tidak mengejar kompatibilitas penuh dengan Laravel, tidak menjalankan paket Laravel, dan belum membuat admin panel, billing, atau realtime.

## 2. Keputusan Teknis Awal

Bagian ini adalah usulan; ubah sebelum mulai menulis kode.

| Aspek      | Usulan                                         | Alasan                                                   |
| ---------- | ---------------------------------------------- | -------------------------------------------------------- |
| PHP        | Mulai dari 8.2, dinaikkan bertahap             | Titik awal; patch keamanan 8.2 berakhir 31 Desember 2026 |
| Namespace  | `Exora\`                                       | Konsisten dengan nama                                    |
| Paket      | Monorepo, `exora/core`, `exora/database`, dst. | Mudah dikembangkan sendiri, tetap bisa dipisah           |
| Standar    | PSR-3, 4, 7, 11, 15, 16                        | Komponen luar mudah dipasang                             |
| Database   | PDO; MySQL/MariaDB dan SQLite dulu             | PostgreSQL menyusul, Oracle belakangan                   |
| Testing    | PHPUnit                                        | Dependensi dev saja; PHPUnit 11 mendukung 8.2            |
| JavaScript | TypeScript + Vite                              | Opsional untuk aplikasi API murni                        |
| CLI        | `php exora`                                    | Padanan `php artisan`                                    |

## 3. Arsitektur

### Lapisan

| Lapisan | Isi                                       | Boleh bergantung pada |
| ------- | ----------------------------------------- | --------------------- |
| Core    | Container, Config, Env, Events, Support   | PHP dan PSR           |
| HTTP    | Request, Response, Router, Middleware     | Core                  |
| Console | Kernel CLI, command, generator            | Core                  |
| Data    | Database, Query Builder, Model, Migration | Core                  |
| Fitur   | View, Auth, Validation, Cache, Queue, AI  | Core, HTTP, Data      |

Aturan utamanya: lapisan bawah tidak boleh mengenal lapisan atas.

### Alur request

```
public/index.php
  -> Application (bootstrap, load config)
  -> Service Provider: register(), lalu boot()
  -> HTTP Kernel
  -> Middleware global
  -> Router (cocokkan route)
  -> Middleware route
  -> Controller / Closure
  -> Response -> kirim -> terminate()
```

## 4. Struktur Folder

### Repo framework

```
exora/
  packages/
    core/       Container, Config, Events, Support
    http/       Request, Response, Router, Middleware
    console/    CLI dan generator
    database/   Query Builder, Model, Migration
    view/       Template engine
    validation/
    auth/
    cache/
    queue/
    ai/         AI SDK
  js/
    client/     HTTP client dan streaming
    adapters/   react, vue, svelte
  skeleton/     Template proyek baru
  docs/
  tests/
```

### Proyek aplikasi

```
my-app/
  app/
    Http/Controllers/
    Http/Middleware/
    Models/
    Providers/
    Ai/Agents/
    Ai/Tools/
  bootstrap/app.php
  config/
  database/migrations/
  public/index.php
  resources/views/
  resources/js/
  routes/web.php, api.php, console.php
  storage/
  tests/
  docs/
  AGENTS.md
  CHANGELOG.md
  .env
  exora
```

### Dokumentasi bawaan

Setiap proyek baru sudah punya tempat dokumentasi yang tetap, baik mode vibe coding aktif maupun tidak.

```
my-app/
  AGENTS.md          pendek, menyuruh AI membaca docs/README.md
  CHANGELOG.md       riwayat perubahan
  docs/
    README.md        aturan dasar dan daftar isi
    01-arsitektur/
    02-database/
    03-api/
    04-fitur/        contoh: fitur-login.md
    05-keputusan/    contoh: 0001-pakai-mysql.md
```

Aturan dasar di `docs/README.md`:

- Semua dokumentasi ada di `docs/`. Pengecualian hanya `README.md`, `AGENTS.md`, dan `CHANGELOG.md` di root.
- Nama file huruf kecil dengan tanda hubung; catatan keputusan diberi nomor urut empat digit.
- Perbarui file yang sudah ada sebelum membuat file baru, lalu cantumkan file baru di daftar isi.
- `CHANGELOG.md` hanya berisi perubahan per versi: Ditambah, Diubah, Diperbaiki, Dihapus.

`php exora docs:check` memeriksa lokasi dan nama file `.md`, dan bisa dijalankan di CI. Panduan framework ikut di dalam paket Exora sesuai versinya, sehingga update tidak menimpa `docs/` milik user.

## 5. Spesifikasi Modul Inti

### 5.1 Container dan Service Provider

- `bind`, `singleton`, `scoped`, `instance`, dan `make`.
- Auto-wiring lewat constructor dengan Reflection; hasilnya di-cache di produksi.
- Provider punya `register()` (hanya binding) dan `boot()` (boleh memakai service lain).
- Error yang jelas untuk dependency melingkar dan class yang tidak bisa dibuat.

### 5.2 Config dan Environment

- `.env` dibaca sekali; `env()` hanya dipakai di folder `config/`.
- `config('app.name')` dengan notasi titik.
- `php exora config:cache` menggabungkan semua config menjadi satu file.

### 5.3 Routing

```php
Route::get('/users/{user}', [UserController::class, 'show'])
    ->name('users.show')
    ->middleware('auth');

Route::prefix('api')->group(function () {
    Route::apiResource('posts', PostController::class);
});
```

- Fitur: parameter opsional, constraint, group, named route, resource route, model binding.
- Route cache untuk produksi.

### 5.4 Request, Response, dan Middleware

- `$request->input()`, `->query()`, `->file()`, `->validate()`.
- Return array otomatis menjadi JSON.
- `response()->json()`, `->stream()`, `redirect()->route()`.
- Middleware mengikuti bentuk `handle($request, Closure $next)`.

### 5.5 Error dan Logging

- Satu exception handler untuk HTML, JSON, dan CLI.
- Halaman debug hanya muncul saat `APP_DEBUG=true`; di produksi pesan internal disembunyikan.
- Logger PSR-3 dengan channel file harian dan stderr.

### 5.6 Console

| Command                                           | Fungsi                |
| ------------------------------------------------- | --------------------- |
| `serve`                                           | Server lokal          |
| `make:controller`, `make:model`, `make:migration` | Generator             |
| `make:agent`, `make:tool`                         | Generator AI          |
| `migrate`, `migrate:rollback`, `migrate:status`   | Skema database        |
| `route:list`, `route:cache`, `config:cache`       | Inspeksi dan optimasi |
| `queue:work`, `test`                              | Worker dan pengujian  |

## 6. Data Layer

### 6.1 Query Builder

```php
DB::table('orders')
    ->where('status', 'paid')
    ->orderByDesc('created_at')
    ->paginate(20);
```

- Selalu memakai prepared statement; nama kolom dari input user wajib di-whitelist.
- Transaksi dengan `DB::transaction()`.
- Grammar terpisah per driver supaya driver baru mudah ditambah.

### 6.2 Model

- Pola Active Record: `find`, `create`, `save`, `delete`.
- Perlindungan mass assignment (`$fillable`), casts, timestamps, soft delete.
- Relasi v1: `hasOne`, `hasMany`, `belongsTo`, `belongsToMany`, dengan eager loading `with()`.
- Mode strict di lokal untuk mendeteksi N+1.

Tidak harus mirip Eloquent. Yang diutamakan adalah efisiensi:

- Relasi dimuat sekaligus untuk seluruh koleksi saat pertama diakses, sehingga N+1 tercegah otomatis.
- `save()` hanya meng-update kolom yang berubah.
- Data besar dibaca bertahap dengan `cursor()` dan `chunk()`.
- Metadata model di-cache supaya Reflection tidak diulang tiap request.

### 6.3 Migration dan Seeder

- Schema Builder dengan `up()` dan `down()`.
- Riwayat batch disimpan di tabel `migrations`.

## 7. View dan Frontend

Frontend bisa ditulis dengan beberapa pilihan, dengan backend yang sama.

| Mode                                      | Cocok untuk                   | Prioritas |
| ----------------------------------------- | ----------------------------- | --------- |
| Template server (`.exo.php`, mirip Blade) | Aplikasi CRUD biasa           | v1        |
| REST API + client TypeScript              | Mobile atau frontend terpisah | v1        |
| Adapter SPA mirip Inertia                 | React, Vue, Svelte            | v2        |

- Template: `@if`, `@foreach`, layout, component; `{{ }}` otomatis di-escape.
- Kontrak adapter cukup satu: server mengirim nama halaman dan props dalam JSON. Setiap framework JS hanya perlu adapter kecil.

## 8. Validation, Auth, dan Keamanan

- Validation: `'email' => 'required|email|unique:users'`, rule custom, pesan multi-bahasa (id dan en).
- Auth v1: session guard untuk web, token guard untuk API, Gate dan Policy.
- Password memakai `password_hash()` (Argon2id jika tersedia).

**Wajib aktif sejak awal:**

- CSRF untuk route web.
- Cookie `HttpOnly`, `Secure`, `SameSite`.
- Regenerasi session saat login.
- Rate limiting untuk login dan endpoint AI.
- Validasi tipe dan ukuran file upload, disimpan di luar `public/`.
- Enkripsi memakai libsodium, tanpa algoritma buatan sendiri.

## 9. Cache, Queue, dan Scheduler

- Cache: driver file dan array di v1, Redis menyusul; API `get`, `put`, `remember`, `forget`.
- Queue: driver `sync` dan `database`; job punya retry, backoff, timeout, dan tabel job gagal.
- Scheduler: satu entri cron menjalankan `php exora schedule:run`.

## 10. AI SDK (`exora/ai`)

Tujuannya: satu API untuk banyak provider, tanpa mengunci aplikasi ke satu vendor.

### Komponen

| Komponen           | Tugas                                                                  |
| ------------------ | ---------------------------------------------------------------------- |
| Provider driver    | Dua format: Anthropic (Claude) dan OpenAI-compatible (GPT dan lainnya) |
| Agent              | Instruksi, model, dan daftar tool                                      |
| Tool               | Fungsi PHP yang boleh dipanggil model                                  |
| Conversation store | Riwayat percakapan di database                                         |
| Structured output  | Jawaban JSON yang divalidasi dengan schema                             |
| Fake               | Provider palsu untuk testing tanpa biaya                               |

### Contoh pemakaian

```php
class SupportAgent extends Agent
{
    public function instructions(): string
    {
        return 'Bantu pelanggan dengan singkat dan jelas.';
    }

    public function tools(): array
    {
        return [new CheckOrderStatus()];
    }
}

$reply = SupportAgent::make()->prompt('Di mana pesanan saya?');

return SupportAgent::make()->stream($request->input('message'));
```

### Kontrak driver

```php
interface AiProvider
{
    public function generate(AiRequest $request): AiResponse;

    /** @return iterable<AiChunk> */
    public function stream(AiRequest $request): iterable;
}
```

### Aturan keamanan

- API key dan nama model hanya dari `.env` atau config, tidak pernah dikirim ke browser.
- Argumen tool dari model diperlakukan sebagai input tidak tepercaya: validasi dan cek hak akses user.
- Aksi yang mengubah atau menghapus data butuh konfirmasi user.
- Batasi jumlah langkah agent, token, dan timeout; catat pemakaian per request.

Urutan pengerjaan: teks dan streaming, lalu tool calling, structured output, dan percakapan. Embedding dan RAG di v2.

## 11. Mode Vibe Coding (`exora/vibe`)

Mode ini membantu programmer yang membangun aplikasi lewat prompt AI, bukan mengetik semua kode sendiri. Statusnya **mati secara default** dan harus diaktifkan per proyek.

### Cara mengaktifkan

```
composer require --dev exora/vibe
php exora vibe:enable     # aktifkan
php exora vibe:status     # cek status
php exora vibe:disable    # matikan
```

Selama belum diaktifkan, tidak ada server MCP atau akses AI bawaan Exora ke proyek.

### Fitur

| Fitur                      | Fungsi                                                                            |
| -------------------------- | --------------------------------------------------------------------------------- |
| File konteks (`AGENTS.md`) | Melengkapi file bawaan dengan command dan konvensi Exora untuk asisten AI         |
| MCP server lokal           | AI bisa membaca daftar route, skema database, config tanpa rahasia, dan log error |
| Dokumentasi untuk AI       | Panduan ringkas sesuai versi Exora yang terpasang, supaya AI tidak menebak API    |
| Generator dari prompt      | `php exora vibe "buat CRUD produk"`, memakai `exora/ai`                           |
| Checkpoint                 | Menyimpan titik balik sebelum AI mengubah file; `vibe:undo` untuk kembali         |

Dua cara pakai: lewat asisten coding yang sudah dipakai (Claude Code, Cursor, dan sejenisnya), atau lewat command `vibe` bawaan.

### Alur kerja

1. Tulis permintaan.
2. AI menyusun rencana dan daftar file yang akan diubah.
3. Programmer melihat diff, lalu menyetujui atau menolak.
4. Perubahan diterapkan, lalu test dan static analysis dijalankan.

### Pagar pengaman

- Hanya berjalan saat `APP_ENV=local`; di produksi selalu ditolak.
- AI tidak boleh membaca `.env` atau mengirim isi data user ke provider.
- Migration, hapus file, dan instalasi paket selalu butuh konfirmasi.
- Checkpoint hanya mengembalikan file, bukan isi database.
- Kode hasil AI tetap harus di-review, terutama auth, query, dan upload.

Dikerjakan setelah fase 4 pada roadmap. File konteks bisa dibuat lebih awal karena paling murah.

## 12. Testing dan Target Kualitas

- Unit test per paket; test HTTP seperti `$this->get('/')->assertOk()`.
- Database test memakai SQLite in-memory.
- CI: test, static analysis (PHPStan), dan format kode (PSR-12).

Target awal berikut masih perkiraan; ukur ulang setelah inti jadi, di mesin yang sama dengan OPcache aktif.

| Ukuran                             | Target                    |
| ---------------------------------- | ------------------------- |
| Memori halaman “hello world”       | Di bawah 2 MB             |
| Waktu boot framework               | Di bawah 5 ms             |
| Dependensi runtime inti            | Hanya paket interface PSR |
| Proyek baru sampai halaman pertama | Di bawah 5 menit          |

## 13. Roadmap

| Fase         | Isi                                          | Selesai jika                             |
| ------------ | -------------------------------------------- | ---------------------------------------- |
| 0. Fondasi   | Monorepo, CI, standar kode                   | Test kosong lulus di CI                  |
| 1. Inti HTTP | Container, Config, Router, Middleware, Error | Bisa membuat API sederhana               |
| 2. Data      | Query Builder, Migration, Model, CLI         | CRUD lengkap berjalan                    |
| 3. Web       | View, Validation, Session, CSRF, Auth        | Aplikasi login + CRUD jadi               |
| 4. AI SDK    | Driver, streaming, tool, fake                | Chat dengan tool berjalan dan bisa dites |
| 5. Pendukung | Cache, Queue, Scheduler                      | Job gagal bisa diulang                   |
| 6. Frontend  | Client TS, adapter React/Vue/Svelte          | Satu contoh per adapter                  |
| 7. Rilis 1.0 | Dokumentasi, skeleton, benchmark             | Dipakai di satu aplikasi nyata           |

Jangan lanjut fase sebelum kriteria selesainya terpenuhi. Mulai pakai untuk aplikasi kecil sejak akhir fase 3.

## 14. Langkah Pertama

1. Cek ketersediaan nama Exora di Packagist, npm, GitHub, dan domain.
2. Buat repo monorepo dan `packages/core`.
3. Tulis Container beserta test-nya.
4. Buat Router dan `public/index.php` sampai `GET /` mengembalikan response.

## 15. Keputusan Awal

- **PHP:** mulai dari 8.2, dinaikkan bertahap.
- **ORM:** tidak harus mirip Eloquent; utamakan cara kerja yang lebih efisien.
- **Database:** MySQL/MariaDB dan SQLite dulu; Oracle tetap akan didukung, tetapi belakangan.
- **AI:** dua driver, format Anthropic dan OpenAI-compatible.
- **Lisensi:** privat dulu, pindah ke MIT setelah lancar dan nyaman dipakai.
