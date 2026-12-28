# Exora App

Aplikasi web yang dibuat dengan [Exora Framework](https://github.com/Ex-Lord-Ryu/Exora-Framework).

## Kebutuhan

- PHP 8.3 atau lebih baru.
- Ekstensi `pdo`, `pdo_sqlite` (atau `pdo_mysql` / `pdo_pgsql`), `mbstring`, `sodium`, `curl`, `json`, `fileinfo`.
- Composer 2.

## Membuat proyek

```bash
composer create-project exora/app my-app
cd my-app
```

Perintah ini memasang dependensi lalu menjalankan `php exora install`: membuat
`.env`, mengisi `APP_KEY`, menyiapkan database, dan menjalankan migration.

Di sebagian terminal (termasuk Windows) Composer tidak meneruskan pertanyaan,
sehingga dipakai bawaan: **auth** dan **SQLite**. Untuk memilih, jalankan:

```bash
php exora install                             # ditanya satu per satu
php exora install --preset=web --db=mysql     # atau langsung
```

| `--preset` | Isi |
| --- | --- |
| `auth` | Daftar, masuk, lupa password, dasbor, profil; verifikasi email (`AUTH_VERIFY_EMAIL`) dan 2FA (`AUTH_TWO_FACTOR`) opsional |
| `web` | Beranda dan Tentang, tanpa akun dan tabel `users` |
| `api` | Satu route web dan `/api/health` |

`install` juga menanyakan bahasa, mode ketat (`--strict`), dan repo Git
(`--git`). Mode ketat menambahkan `declare(strict_types=1)` ke file proyek.

Jenis proyek dipilih sekali: `web` dan `api` **menghapus file** yang tidak
dipakai. Database (`--db=sqlite|mysql|pgsql`) bisa diganti kapan saja; untuk
MySQL dan PostgreSQL, buat dulu databasenya.

## Menjalankan

```bash
php exora serve
```

Buka `http://127.0.0.1:8000`. Untuk port lain: `php exora serve --port=8080`.

Jika proyek diambil dengan `git clone`, siapkan dulu:

```bash
composer install
php exora install
```

## Konfigurasi

Atur lewat file `.env`. Jangan commit file ini.

| Variabel | Fungsi |
| --- | --- |
| `APP_ENV` | `local` saat pengembangan, `production` di server |
| `APP_DEBUG` | Tampilkan detail error. Wajib `false` di server |
| `APP_KEY` | Kunci enkripsi, dibuat oleh `key:generate` |
| `APP_LOCALE` | Bahasa awal: `id` atau `en` |
| `APP_LOCALES` | Bahasa yang bisa dipilih pengunjung (bawaan `id,en`) |
| `DB_CONNECTION` | `sqlite` (bawaan), `mysql`, atau `pgsql` |
| `SESSION_LIFETIME` | Umur sesi tanpa aktivitas, dalam menit |
| `SESSION_SECURE` | Kosong berarti otomatis: cookie `Secure` saat HTTPS atau produksi |
| `CACHE_DRIVER` | `file` atau `array` |
| `QUEUE_CONNECTION` | `database` atau `sync` |
| `LOG_CHANNEL`, `LOG_LEVEL` | Tujuan log (`file`, `stderr`, `null`) dan level minimum |
| `AI_PROVIDER` | `anthropic`, `openai`, atau `fake` |
| `ANTHROPIC_API_KEY`, `OPENAI_API_KEY` | API key provider yang dipakai |
| `ANTHROPIC_MODEL`, `OPENAI_MODEL` | Model; kosong berarti bawaan |
| `OPENAI_BASE_URL` | Endpoint untuk layanan yang kompatibel dengan OpenAI |

Untuk MySQL atau PostgreSQL, lihat [panduan database](docs/02-database/skema-awal.md).

## Struktur folder

```
app/                  controller, model, middleware, provider, agent AI
bootstrap/            pendaftaran service provider dan perintah CLI
config/               konfigurasi
database/             migration dan seeder
docs/                 dokumentasi proyek
public/               document root web server
resources/            view dan asset
routes/web.php        halaman, memakai session dan CSRF
routes/api.php        API, tanpa session dan CSRF
routes/console.php    jadwal
lang/                 terjemahan (teks tampil; dipilih lewat APP_LOCALE)
storage/              database SQLite, log, session, cache
tests/                test PHPUnit
```

Di server, arahkan document root ke `public/`.

## Perintah yang sering dipakai

| Perintah | Fungsi |
| --- | --- |
| `php exora list` | Daftar semua perintah |
| `php exora make:model Product` | Buat model |
| `php exora make:controller ProductController` | Buat controller |
| `php exora make:migration create_products_table` | Buat migration |
| `php exora db:backup` | Cadangkan database |
| `php exora vibe:enable` | Siapkan untuk asisten AI |
| `php exora vibe:undo` | Kembalikan file ke checkpoint terakhir |
| `php exora vibe "..."` | AI mengubah proyek setelah kamu setujui |
| `php exora tinker` | Coba kode PHP di aplikasi |
| `php exora route:cache` | Percepat route di server |
| `php exora down` / `up` | Mode perbaikan |
| `php exora make:crud Product name:string price:integer` | Halaman tambah, ubah, hapus beserta test |
| `php exora make:request StoreProduct` | Aturan satu form |
| `php exora make:policy Product` | Izin per data |
| `php exora make:factory Product` | Data contoh untuk test dan seeder |
| `php exora make:test Product` | Buat test |
| `php exora make:command SendReport` | Perintah console sendiri |
| `php exora install` | Siapkan proyek dan database |
| `php exora doctor` | Cek PHP, pengaturan, folder, dan database |
| `php exora lang:add ja` | Siapkan bahasa baru di `lang/` |
| `php exora lang:check` | Cari teks yang belum diterjemahkan |
| `php exora migrate` | Jalankan migration |
| `php exora migrate:fresh --seed` | Kosongkan database, migrate ulang, isi data |
| `php exora db:seed` | Akun contoh (hanya `APP_ENV=local`) |
| `php exora storage:link` | Sajikan `storage/app/public` di `/storage` |
| `php exora route:list` | Daftar route |
| `php exora queue:work` | Proses antrian |
| `php exora schedule:run` | Jalankan jadwal, panggil tiap menit lewat cron |
| `composer test` | Jalankan test |

## Dokumentasi

- [Dokumentasi proyek](docs/README.md)
- [Panduan untuk asisten AI](AGENTS.md)
- [Catatan perubahan](CHANGELOG.md)
