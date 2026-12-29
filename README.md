# Exora Framework

Framework PHP yang ringan dan modular, dengan rasa API seperti Laravel dan siap untuk aplikasi berbasis AI.

Versi 1.11.0 · PHP 8.3+ · Lisensi [MIT](LICENSE)

## Daftar isi

- [Fitur](#fitur)
- [Kebutuhan](#kebutuhan)
- [Mulai cepat](#mulai-cepat)
- [Contoh kode](#contoh-kode)
- [Paket](#paket)
- [Contoh aplikasi](#contoh-aplikasi)
- [Dokumentasi](#dokumentasi)
- [Pengembangan framework](#pengembangan-framework)

## Fitur

- **Web:** router, middleware, controller dengan dependency injection, template `.exo.php`, validasi.
- **Data:** query builder, ORM, migration, dan seeder untuk SQLite, MySQL, dan PostgreSQL.
- **Keamanan:** session, CSRF, guard session dan token, Gate, Policy, rate limiter.
- **Latar belakang:** cache, antrian, dan scheduler, juga dengan Redis.
- **Akun:** verifikasi email dan verifikasi dua langkah.
- **Alat:** `make:crud` dan generator lain, mode perbaikan, cadangan database, `tinker`.
- **Vibe coding:** panduan dan server MCP untuk asisten AI, `php exora vibe` dengan persetujuan, dan `vibe:undo`. Mati sampai dinyalakan.
- **Dokumen:** PDF (faktur, slip gaji, laporan, struk, QR, barcode) dan Excel (desain, PivotTable, merapikan dan mengimpor file), tanpa pustaka tambahan.
- **File:** penyimpanan (lokal dan S3), email, notifikasi, dan pengolahan gambar unggahan.
- **Bahasa:** Indonesia dan Inggris bawaan, bahasa lain bisa ditambahkan.
- **AI:** provider Anthropic dan OpenAI-compatible, agent, tool, structured output, percakapan.
- **Frontend:** HTTP client TypeScript dan adapter React, Vue, serta Svelte.

## Kebutuhan

- PHP 8.3 atau lebih baru.
- Ekstensi `pdo`, `pdo_sqlite` (atau `pdo_mysql` / `pdo_pgsql`), `mbstring`, `sodium`, `curl`, `json`, `fileinfo`, `openssl`.
- Opsional: `gd` (gambar), `zip` dan `xmlreader` (XLSX), `zlib` (PDF lebih kecil).
- Composer 2.
- Node.js 20+, hanya untuk paket JavaScript.

## Mulai cepat

```bash
composer create-project exora/app my-app
cd my-app
php exora migrate
php exora serve
```

Buka `http://127.0.0.1:8000`.

Atau pasang perintah `exora new`, yang menanyakan preset, database, bahasa, dan Git:

```bash
composer global require exora/installer
exora new my-app
```

Untuk mengembangkan framework, buat proyek dari checkout repositori ini:

```bash
composer install
php exora new ../my-app --dev
cd ../my-app
composer install
php exora migrate
php exora serve
```

`--dev` membuat proyek memakai source framework di checkout ini, sehingga perubahan langsung terasa.

## Contoh kode

Route:

```php
$router->get('/products/{id}', [ProductController::class, 'show'])->name('products.show');
```

Validasi di controller:

```php
$data = $request->validate([
    'name' => 'required|string|max:100',
    'photo' => 'nullable|image',
]);
```

Agent AI:

```php
class SupportAgent extends Agent
{
    public function instructions(): string
    {
        return 'Bantu pelanggan dengan singkat dan jelas.';
    }
}

$reply = SupportAgent::make()->prompt('Halo');
```

## Paket

Semua paket PHP dipasang lewat satu paket `exora/exora`.

| Paket | Isi |
| --- | --- |
| `exora/core` | Container, config, env, event, log, enkripsi |
| `exora/http` | Request, response, router, middleware, exception handler |
| `exora/console` | CLI `php exora` dan generator |
| `exora/database` | Koneksi, query builder, schema, migration, ORM |
| `exora/view` | Template `.exo.php`, layout, component, adapter halaman SPA |
| `exora/validation` | Rule string, custom rule, pesan bahasa Indonesia dan Inggris |
| `exora/session` | Session file dan array, CSRF |
| `exora/auth` | Guard session dan token, Gate, Policy, rate limiter |
| `exora/cache` | Store file dan array |
| `exora/queue` | Driver sync dan database, retry, backoff, job gagal |
| `exora/scheduler` | Jadwal gaya cron |
| `exora/ai` | Provider, agent, tool, structured output, percakapan |
| `exora/storage` | Disk lokal |
| `exora/mail` | Email, driver `log` dan `smtp` |
| `exora/image` | Perkecil, potong, dan simpan ulang gambar |
| PDF (`Exora\Pdf`) | Dokumen, template, struk, QR, barcode; Dompdf opsional |
| Excel (`Exora\Excel`) | XLSX dan CSV: desain, PivotTable, merapikan, impor |

| Paket JavaScript | Isi |
| --- | --- |
| `@exora/client` | HTTP client TypeScript dan SSE |
| `@exora/adapter-core` | Dasar bersama untuk adapter SPA |
| `@exora/react`, `@exora/vue`, `@exora/svelte` | Adapter SPA |

## Contoh aplikasi

Jalankan dari root repositori, setelah `composer install`.

| Folder | Isi | Cara menjalankan |
| --- | --- | --- |
| `examples/hello-world` | Routing dan middleware | `php -S 127.0.0.1:8000 -t examples/hello-world/public` |
| `examples/crud` | REST API produk | `php examples/crud/exora migrate`, lalu `php examples/crud/exora serve` |
| `examples/web` | Login dan CRUD dengan view | `php examples/web/exora migrate`, lalu `php examples/web/exora serve` |
| `examples/ai-chat` | Chat dengan agent dan tool, tanpa API key | `php examples/ai-chat/exora migrate`, lalu `php examples/ai-chat/exora serve` |
| `examples/jobs` | Antrian dan scheduler | `php examples/jobs/exora migrate`, `dispatch:demo`, lalu `queue:work` |

## Dokumentasi

- [Panduan framework](packages/console/resources/docs/README.md)
- [Catatan perubahan](CHANGELOG.md)
- [Rencana pengembangan](docs/Exora%20%E2%80%94%20Rencana%20Pengembangan.md)
- [Kerangka awal](docs/Exora%20Framework%20%E2%80%94%20Kerangka%20Awal.md)

Skeleton untuk proyek baru ada di repositori [Exora-Skeleton](https://github.com/Ex-Lord-Ryu/Exora-Skeleton).

## Pengembangan framework

```bash
composer install
composer test       # PHPUnit
composer analyse    # PHPStan level 8
composer cs:check   # PSR-12 (cs:fix untuk memperbaiki)

npm install
npm test            # Vitest
npm run typecheck   # TypeScript
npm run build       # build paket JavaScript

bash scripts/e2e-new-project.sh   # buat proyek dari nol, lalu panggil / dan POST API
php benchmark/run.php
```

Folder `skeleton/` dan repositori Exora-Skeleton harus diubah bersamaan.

## Lisensi

[MIT](LICENSE).
