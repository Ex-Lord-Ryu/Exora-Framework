# Changelog

Semua perubahan penting proyek ini dicatat di file ini.

Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versi mengikuti [Semantic Versioning](https://semver.org/).
Gunakan hanya bagian **Ditambah**, **Diubah**, **Diperbaiki**, dan **Dihapus**.

## [1.12.0] - 2026-12-30

### Ditambah

- `REDIS_USERNAME`, `REDIS_DB`, `S3_PREFIX`, `S3_PATH_STYLE`, dan
  `AI_CONVERSATIONS` sebagai contoh di `.env.example`.

Membutuhkan `exora/exora` 1.12.0.

## [1.11.0] - 2026-12-29

### Ditambah

- `APP_CURRENCY` di `.env.example` dan `config/app.php`; gaya halaman hasil generator.

Membutuhkan `exora/exora` 1.11.0.

## [1.10.0] - 2026-12-29

### Ditambah

- Halaman konfirmasi password, tabel `api_tokens`, `AUTH_REGISTRATION`, batas
  tebakan per akun, pemberitahuan ganti email, `.htaccess` di akar proyek.

### Diubah

- `script-src 'self'` lewat `config/security.php`.

Membutuhkan `exora/exora` 1.10.0.

## [1.9.1] - 2026-12-29

### Diubah

- Password baru tidak boleh yang umum ditebak.

### Diperbaiki

- Kolom aksi tabel lebar tetap terlihat.

Membutuhkan `exora/exora` 1.9.1.

## [1.9.0] - 2026-12-29

### Ditambah

- Tabel `role_permissions` dan pilihan peran di halaman pengguna.
- Pencarian pada `<select>` panjang (juga ke server) dan CSS tautan halaman.
- Daftar tabel dan halaman bawaan di `docs/`.

### Diubah

- `strict_mode` aktif bila `APP_ENV=local`: relasi yang belum dimuat menjadi error.
- Halaman pengguna memakai `links()`.

Membutuhkan `exora/exora` 1.9.

## [1.8.0] - 2026-12-28

### Ditambah

- Preset `web` dan `api`: `DatabaseSeeder` kosong untuk `migrate:fresh --seed`.
- `AI_CONVERSATIONS` di `config/ai.php`.
- `TestCase`: `actingAs`, upload, header, JSON, `put`, `patch`, `delete`, dan `assertSessionHasErrors`.

Membutuhkan `exora/exora` 1.8.

## [1.7.0] - 2026-12-28

### Ditambah

- Test untuk hapus akun, sambungan akun sosial, dan perubahan role.

### Diubah

- Payload tabel `jobs` dan `failed_jobs` memakai `longText`.

### Diperbaiki

- Admin terakhir tidak bisa menghapus akunnya selama masih ada pengguna lain.
- Memutus akun sosial meminta password.
- Perubahan role tidak lagi mencatat perangkat dan IP admin.

Membutuhkan `exora/exora` 1.7.

## [1.6.0] - 2026-12-28

### Diubah

- Tampilan lebih ringkas di PC dan HP: ikon menu, navigasi bawah, tabel
  berbentuk daftar di HP, dan pengaturan dua kolom.
- Halaman Tentang menjelaskan isi Exora dan menaut ke GitHub.
- Menghapus pengguna memakai kotak konfirmasi.

Membutuhkan `exora/exora` 1.6.

## [1.5.0] - 2026-12-26

### Ditambah

- Masuk dengan Google dan GitHub (OAuth, dengan PKCE), serta sambungkan atau
  putuskan dari halaman Keamanan.
- Panel admin: peran admin, halaman Pengguna, `php exora admin:add`, dan
  `php exora make:admin`.
- Enam tema warna yang bisa dipilih pengunjung: `APP_THEME` dan
  `APP_THEME_PICKER`.

### Diubah

- Tampilan lebih nyaman di mata: hitam-putih dengan kontras yang lebih lembut,
  menu samping tidak lagi hitam pekat, dan kartu dasbor tanpa garis kotak-kotak.
  Proyek lama tidak berubah; untuk mengambilnya, salin `public/css/app.css`.

## [1.4.2] - 2026-12-26

### Ditambah

- `TRUSTED_PROXIES` di `config/app.php`, dan `LOG_DAYS` (bawaan 14) di `config/logging.php`.

## [1.4.1] - 2026-12-26

### Ditambah

- `public/.htaccess` untuk Apache (Laragon, XAMPP, cPanel).
- `ANTHROPIC_BASE_URL` dan `ANTHROPIC_AUTH` di `config/ai.php`.

### Diubah

- Blok AI di `.env.example` dikelompokkan per penyedia.

## [1.4.0] - 2026-12-24

### Ditambah

- Siap untuk asisten AI lewat `php exora vibe:enable`.
- `php exora vibe:undo`: kembali ke checkpoint, juga saat aplikasi rusak.
- `php exora vibe "..."`: perubahan oleh AI dengan persetujuan.
- Disk `s3` di `config/filesystems.php`, dipilih lewat `FILESYSTEM_DISK`; foto
  profil ikut disk bawaan.
- Redis untuk cache, antrean, dan session (`config/redis.php`).
- Verifikasi email, dinyalakan dengan `AUTH_VERIFY_EMAIL=true`.
- Verifikasi dua langkah, dinyalakan dengan `AUTH_TWO_FACTOR=true`.

### Diubah

- Route health pindah ke `StatusController` dan `bootstrap/http.php` membaca
  cache route, sehingga `route:cache` bisa dipakai.
- Zona waktu diatur `APP_TIMEZONE`.
- `config/cors.php`, `config/security.php`, dan halaman perbaikan (503).
- Gaya untuk halaman `make:crud` (textarea, judul daftar, nomor halaman).
- Folder `database/factories` ikut autoload, dan `TestCase::app()` bisa dipakai
  di test.
- File PHP tidak lagi memakai `declare(strict_types=1)`; pilih mode ketat saat
  `php exora install` bila diinginkan.

### Diperbaiki

- Test yang diulang dalam semenit tidak lagi tertahan batas percobaan.

## [1.3.0] - 2026-12-24

### Ditambah

- Foto profil diperkecil di browser dan di server menjadi 512 x 512; batas
  unggahan naik menjadi 10 MB bila `gd` tersedia. Butuh `exora/exora` 1.3.
- Contoh PDF dan Excel di `docs/04-fitur/pdf-dan-excel.md`.
- Tombol ganti bahasa (Indonesia dan Inggris); daftar bahasa di `APP_LOCALES`.

### Diubah

- Kunci terjemahan dan komentar kode kini berbahasa Inggris. Teks Indonesia
  pindah ke `lang/id.php`.

## [1.2.1] - 2026-12-24

### Ditambah

- Contoh test di `tests/`, dijalankan dengan `composer test`.
- `bootstrap/http.php`, dipakai bersama oleh `public/index.php` dan test.
- Halaman error 413.

### Diperbaiki

- Lamanya jawaban "lupa password" tidak lagi menunjukkan email mana yang
  terdaftar (`auth.reset_response_seconds`, bawaan 2 detik).

## [1.2.0] - 2026-12-24

Butuh `exora/exora` 1.2.

### Ditambah

- `composer create-project` menjalankan `php exora install` (`--preset`,
  `--db`); akun contoh lewat `php exora db:seed` saat `APP_ENV=local`.
- Menu samping yang bisa ditutup di HP, topbar dengan menu user, riwayat
  aktivitas akun, serta komponen `table` dan `modal`.
- Dasbor, profil (nama, email, foto), ganti password, keluarkan perangkat
  lain, dan hapus akun. Batas foto 2 MB; pastikan `upload_max_filesize` di
  `php.ini` minimal sebesar itu.
- Halaman akun: daftar, masuk ("ingat saya"), lupa dan atur ulang password,
  serta dasbor. Jalankan `php exora migrate`, dan isi `APP_URL` dan `MAIL_*`
  di `.env` agar email reset terkirim.
- Tampilan dasar hitam-putih: `public/css/app.css`, mode terang/gelap, layout, komponen formulir, halaman error 403, 404, 419, 429, dan 500, serta `lang/en.php`.
- `config/filesystems.php`, `config/mail.php`, dan folder `storage/app`.
- Koneksi `pgsql` di `config/database.php`.
- Alias middleware `guest` dan `retry_after` di `config/queue.php`.

### Diubah

- `bootstrap/app.php` dan `exora` jadi ringkas: provider dan command bawaan didaftarkan framework.
- Route memakai `Route::get()`.
- PHP minimal 8.3. PHP 8.2 tidak lagi didukung.

## [1.0.2] - 2026-12-23

### Ditambah

- `.env.example` memuat pengaturan database, sesi, cache, antrian, log, dan AI.
- `config/logging.php` (`LOG_CHANNEL`, `LOG_LEVEL`).
- Variabel `DB_CHARSET`, `DB_SOCKET`, `SESSION_LIFETIME`, `ANTHROPIC_MODEL`, dan `OPENAI_MODEL`. `AI_MODEL` tetap dipakai sebagai cadangan.
- Panduan pindah dari SQLite ke MySQL.

### Diperbaiki

- `DB_DATABASE` yang kosong kembali ke path SQLite bawaan.
- Dokumentasi database tidak lagi menyebut tabel antrian dibuat otomatis.

## [1.0.1] - 2026-12-23

### Diubah

- Membutuhkan `exora/exora` 1.0.1.
- Route web memakai grup middleware `web` (session + CSRF); route API tidak.
- Lisensi `MIT`.

### Diperbaiki

- Folder `storage/` tersedia sejak proyek dibuat.
- Tabel antrian dibuat lewat migration.

## [1.0.0] - 2026-12-23

### Ditambah

- Struktur aplikasi awal Exora: routing web dan API, view `.exo.php`, session + CSRF, validation, auth, cache, queue, scheduler, dan AI SDK.
- Dokumentasi proyek di `docs/`.
