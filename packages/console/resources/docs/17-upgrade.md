# Upgrade

## Dari 1.11.0 ke versi berikutnya (perbaikan hasil audit)

```
composer update exora/exora
php exora view:clear
```

Berlaku otomatis. Periksa bila aplikasi Anda bergantung pada perilaku lama:

- Method model yang bukan relasi tidak lagi dipanggil lewat properti. Beri
  relasi return type turunan `Relation`.
- `find()` memakai `$primaryKey` model.
- `.env`: `"true"` dan `"null"` dalam kutip kini teks. Hapus kutipnya bila yang
  dimaksud nilai boolean.
- Container tidak lagi mengisi `null` saat dependensi gagal dibuat.
- `Response::stream()` menjalankan callback saat response dikirim, setelah
  session disimpan; stream-nya tidak bisa di-seek.
- Parameter route `int`/`float` yang tidak cocok menjadi 404.
- Argumen tool AI divalidasi terhadap seluruh schema.
- `@exora/react`: oper `createElement` dari `react` di opsi adapter.

Halaman `make:crud` yang sudah dibuat tidak berubah. Untuk menangani foto rusak
dan ekspor terpotong di sana, bandingkan dengan hasil generator yang baru.

## Dari 1.10.0 ke 1.11.0

```
composer update exora/exora
php exora view:clear
```

Isi `APP_CURRENCY` di `.env` (mis. `IDR`). Halaman yang sudah dibuat tidak
berubah; field `money`, `image`, `file`, halaman detail, dan ekspor hanya pada
`make:crud` / `make:admin` berikutnya, yang juga menambahkan gayanya ke
`public/css/app.css`.

`FormRequest` dan `$request->validate()` kini melihat berkas yang diunggah.

## Dari 1.9.1 ke 1.10.0

```
composer update exora/exora
php exora view:clear
```

Berlaku otomatis: session berakhir 7 hari setelah login (ubah lewat
`session.absolute_lifetime`), dan `make:crud` / `make:admin` berikutnya memakai
format angka serta tanggal yang baru.

Berkas aplikasi tidak diperbarui Composer. Untuk memakai fitur barunya di proyek
lama, salin dari Exora-Skeleton:

- Token berizin: `database/migrations/2026_12_29_000010_create_api_tokens_table.php`,
  lalu `php exora migrate`.
- Middleware `ability`, `confirm`, `signed`: alias di `bootstrap/http.php`.
- Konfirmasi password: `ConfirmPasswordController`, `views/auth/confirm.exo.php`,
  dua route `/confirm-password`, dan teksnya di `lang/`.
- Batas per akun dan tutup pendaftaran: `LoginController`,
  `PasswordResetController`, `routes/auth.php`, `config/auth.php`.
- Pemberitahuan ganti email: `app/Support/EmailChangedMail.php` dan
  `ProfileController`.
- `.htaccess` di akar proyek, dan `script-src` di `config/security.php` (hapus
  bila halaman Anda memakai skrip inline atau CDN).

## Dari 1.9.0 ke 1.9.1 (perbaikan keamanan)

```
composer update exora/exora
php exora view:clear
```

Periksa bila proyek Anda memakai ini:

- **Di belakang proxy atau load balancer** (Nginx di depan, Cloudflare, dan
  sejenisnya): isi `TRUSTED_PROXIES` di `.env`. Tanpa itu `X-Forwarded-Proto`
  kini diabaikan, sehingga aplikasi menganggap koneksinya HTTP.
- Token API mati saat password diganti atau direset, dan saat "keluar dari
  perangkat lain". Buat token baru setelahnya.
- Aturan `url` menolak skema selain `http` dan `https`.
- Route `throttle` tidak lagi memisahkan hitungan per header `Authorization`.
  Taruh `auth:token` sebelum `throttle` agar dihitung per akun.
- `make:crud` menolak `belongs:User`; pakai `make:admin`.

Berkas aplikasi tidak ikut diperbarui oleh Composer. Untuk proyek lama,
tambahkan `|uncommon_password` pada aturan password di `RegisterController`,
`PasswordResetController`, dan `SecurityController`.

## Dari 1.8.0 ke 1.9.0

```
composer update exora/exora
php exora view:clear
```

Periksa bila proyek Anda memakai ini:

- Parameter route yang bertipe class model kini otomatis diisi dari database
  (404 bila tidak ada).
- Model dengan method `scopeX()` kini bisa dipanggil sebagai `x()`.
- Method buatan sendiri bernama `load`, `increment`, `touch`, `replicate`,
  `morphMap`, atau `getChanges` di model kini bentrok. Ganti namanya.
- Ability yang tidak punya policy dan tidak di-`define` kini dicari di tabel
  `role_permissions` (bila tabelnya ada).
- Di Windows, `queue:work` menjalankan job yang punya `timeout` di proses
  terpisah. Job yang melewati batas kini benar-benar dihentikan.
- `make:admin` menaruh controller di `app/Http/Controllers/Admin/`. Berkas yang
  sudah dibuat sebelumnya tidak dipindah.

Berkas aplikasi tidak ikut diperbarui oleh Composer. Untuk proyek lama:

**Peran dan izin.** Buat migration (`php exora make:migration
create_role_permissions_table --create=role_permissions`) dengan `id()`,
`string('role', 50)`, `string('permission', 100)`, dan
`unique(['role', 'permission'])`, lalu `php exora migrate`.

**Kolom `jobs` dari proyek sebelum 1.7.0** (MySQL, payload di atas 64 KB):

```php
// database/migrations/…_widen_jobs_payload.php, di dalam up()
Schema::table('jobs', function (Blueprint $table): void {
    $table->longText('payload')->change();
});
Schema::table('failed_jobs', function (Blueprint $table): void {
    $table->longText('payload')->change();
    $table->longText('exception')->change();
});
```

**Opsional, salin dari Exora-Skeleton:** `strict_mode` di `config/database.php`
(lazy loading menjadi error di lokal), `/storage/queue-restart` di `.gitignore`,
serta CSS `.pagination` dan pencarian pada `<select>` di `public/`.

## Dari 1.7.0 ke 1.8.0

```
composer update exora/exora
```

Periksa bila proyek Anda memakai ini:

- `selectRaw()` tanpa `select()` tidak lagi ikut mengambil `*`. Bila kolom lain
  dipakai, tulis `select('*')->selectRaw(...)`.
- Kode yang punya method sendiri bernama `saving`, `saved`, `creating`,
  `created`, `updating`, `updated`, `deleting`, `deleted`, atau `observe` di
  model kini bentrok dengan event. Ganti namanya.
- `lockForUpdate()` pada `sum()` dan agregat lain kini benar-benar mengunci. Di
  PostgreSQL gabungan itu melempar error.

## Dari 1.6.2 ke 1.7.0

```
composer update exora/exora
php exora view:clear
```

Periksa bila proyek Anda memakai ini:

- `where('col', null)` kini berarti `col is null` (dan `!=` berarti `is not null`). Periksa query yang nilainya bisa kosong dari input pengguna.
- Nama tabel otomatis untuk model berakhiran khusus berubah: `Status` menjadi `statuses`, `Address` menjadi `addresses`. Bila tabel lama Anda memakai nama lama, tulis `protected string $table`.
- Job di antrean menyimpan kunci model, bukan salinannya. Saat jalan, data dibaca ulang dari database: perubahan yang belum disimpan tidak ikut, dan model yang sudah dihapus membuat job gagal.
- `Http::fake([...])` melempar error untuk alamat yang tidak cocok. Tambahkan `'*' => 200` di akhir bila sengaja.
- Template PDF melempar error untuk angka berformat (`1.500.000`, `Rp 1500`). Kirim angka polos.
- Parameter route sudah di-decode; jangan `urldecode` lagi.
- MySQL: kolom `timestamp` baru dibuat sebagai `datetime`. Kolom lama tidak berubah.
- MySQL: payload job di atas 64 KB butuh kolom besar. Untuk proyek lama:

Berkas aplikasi tidak ikut diperbarui oleh Composer. Proyek yang dibuat
sebelum 1.7.0 perlu menyalin perbaikan ini dari Exora-Skeleton bila dipakai:
`SecurityController` (admin terakhir), `SocialController` dengan
`account/security.exo.php` (password saat memutus), dan `ActivityLog` dengan
`Admin/UserController` (catatan perubahan role).

```sql
ALTER TABLE jobs MODIFY payload LONGTEXT NOT NULL;
ALTER TABLE failed_jobs MODIFY payload LONGTEXT NOT NULL, MODIFY exception LONGTEXT NOT NULL;
```

## Dari 1.6.1 ke 1.6.2

```
composer update exora/exora
php exora view:clear
```

Periksa bila proyek Anda memakai ini:

- `update()` atau `delete()` setelah `limit()`, `offset()`, atau `join()` kini melempar error. Ambil dulu kuncinya, lalu pakai `whereIn()`.
- `validated()` tidak lagi memuat kunci di dalam array yang tidak punya aturan.
- `date` menolak tanggal relatif (`next friday`) dan tanggal yang tidak ada; `required` menolak spasi saja.
- Jadwal dengan hari bulan **dan** hari minggu sekaligus kini berjalan bila salah satunya cocok, seperti cron.
- `schedule:run` keluar dengan kode 1 bila ada tugas gagal.
- `key:generate` butuh `--force` bila `APP_KEY` sudah ada.
- Job yang tidak bisa dibaca masuk ke `failed_jobs`, tidak lagi melempar error.

## Dari 1.6.0 ke 1.6.1

```
composer update exora/exora
php exora view:clear
php exora config:clear
```

Yang perlu diperhatikan:

- Perintah menolak opsi yang tidak dikenal; `--help` hanya menampilkan bantuan.
- `migrate:rollback` dan `db:seed` di production wajib `--force`.
- `insert()` banyak baris menolak baris yang kolomnya berbeda dari baris pertama.
- `User` bawaan tidak lagi menyertakan `password`, `api_token`, dan `remember_token` di JSON.
- `@auth`, `@guest`, `@can`, `@cannot`, `@csrf` kini dijalankan. `@switch` ditolak.

## Dari 1.5.0 ke 1.6.0

```
composer update exora/exora
```

`@include` dengan data kini mendahulukan data yang dikirim atas variabel bernama sama di halaman induk. Jalankan `php exora view:clear` bila perlu.

Tampilan baru ada di berkas proyek, jadi proyek lama tidak berubah. Untuk memakainya, salin dari proyek 1.6.0: `public/css/app.css`, `public/js/app.js`, seluruh `resources/views/components` dan `resources/views/layouts`, `dashboard.exo.php`, `account/`, `admin/users`, `auth/social.exo.php`, `app/Http/Controllers/DashboardController.php`, dan teks baru di `lang/`.

## Dari 1.4.2 ke 1.5.0

```
composer update exora/exora
```

Proyek lama tetap berjalan tanpa diubah. Tampilan baru, tema, dan halaman admin ada di berkas proyek, jadi salin dari proyek 1.5.0 bila mau memakainya. Untuk halaman admin: `database/migrations/2026_12_23_000007_add_role_to_users_table.php` (lalu `php exora migrate`), `routes/admin.php` dan baris `require`-nya di `routes/auth.php`, alias `'admin'` di `bootstrap/http.php`, `app/Http/Controllers/Admin`, `app/Support/DeleteAccount.php`, `resources/views/admin`, menu di `layouts/panel.exo.php`, teks di `lang/`, dan bagian "Admin pages" di `public/css/app.css`.

Untuk masuk dengan Google/GitHub: `config/auth.php` (bagian `social`), `database/migrations/2026_12_23_000008_create_social_accounts_table.php`, `app/Support/SocialAccounts.php`, `app/Http/Controllers/Auth/SocialController.php`, route `/auth/...` dan `/account/social/...`, `resources/views/auth/social.exo.php` beserta `@include` di halaman masuk dan daftar, bagian "Connected accounts" di halaman Keamanan, teks di `lang/`, dan panggilan `SocialAccounts::forget` di `PasswordResetController` dan `DeleteAccount`.

## Dari 1.4.1 ke 1.4.2

```
composer update exora/exora
```

Tidak ada migration baru.

- `redirect()->back()` sekarang hanya kembali ke alamat di situs ini.
- Di belakang reverse proxy atau Cloudflare: tambahkan `TRUSTED_PROXIES`, dan untuk membatasi log `LOG_DAYS`. Proyek lama perlu baris konfigurasinya, lihat panduan `16-install`. Tanpa baris itu perilakunya tetap seperti sebelumnya.

## Dari 1.4.0 ke 1.4.1

```
composer update exora/exora
```

Tidak ada migration baru. Berkas proyek tidak berubah sendiri, jadi salin bila perlu:

- Memakai Apache (termasuk Laragon dan XAMPP): buat `public/.htaccess`, isinya ada di panduan `16-install`.
- Memakai penyedia AI lain yang kompatibel: tambahkan `base_url` di `config/ai.php`, lihat panduan `09-ai`.

## Dari 1.3.x ke 1.4.0

```bash
composer require "exora/exora:^1.4"
php exora view:clear
php exora doctor
php exora migrate
```

Kode yang ada tetap berjalan. Yang berubah perilakunya:

| Perubahan | Bila mengganggu |
| --- | --- |
| Halaman tidak bisa dipasang dalam frame situs lain (`X-Frame-Options: SAMEORIGIN`), ditambah dua header keamanan | salin `config/security.php` dari skeleton dan ubah |
| `Gate::authorize()` yang menolak menjadi 403, `findOrFail()` yang gagal menjadi 404 (sebelumnya 500) | sesuaikan test yang mengharapkan 500 |
| `storage()` dan `StorageManager` mengembalikan `Exora\Storage\Disk` | ganti type hint `LocalDisk` menjadi `Disk` |
| `make:migration create_posts_table` memakai tabel `posts` | hanya untuk migrasi baru |

File PHP proyek lama tidak diubah, termasuk `declare(strict_types=1)`.

### Yang tidak datang lewat `composer update`

Berkas ini milik aplikasi. Salin dari [Exora-Skeleton](https://github.com/Ex-Lord-Ryu/Exora-Skeleton)
bila fiturnya dipakai:

| Fitur | Yang disalin atau diubah |
| --- | --- |
| `vibe:undo` saat aplikasi rusak | file `exora` di akar proyek (salin saja, aman) |
| `route:cache` | `bootstrap/http.php` dan route health di `StatusController` |
| `make:factory` | tambahkan `"Database\\Factories\\": "database/factories/"` ke autoload, lalu `composer dump-autoload` |
| Verifikasi email dan dua langkah | controller, view, route, middleware `verified`, dan migrasinya |
| Redis, S3, CORS, zona waktu | `config/redis.php`, `config/filesystems.php`, `config/cors.php`, `APP_TIMEZONE` |

`php exora vibe:enable` bisa langsung dijalankan di proyek lama.

## Dari 1.2.x ke 1.3.0

Aktifkan ekstensi PHP `mbstring` (kini wajib), lalu:

```bash
composer require "exora/exora:^1.3"
php exora view:clear
php exora doctor
```

Kode yang ada tetap berjalan: `Pdf::view()`, `Pdf::html()`, `Excel::save()`,
`download()`, `read()`, dan `import()` tidak berubah. Dompdf hanya dibutuhkan
untuk PDF dari view atau HTML.

Perbedaan yang mungkin terlihat:

- Baris terjemahan yang kosong kini menampilkan teks aslinya.
- Pesan validasi untuk bahasa selain Indonesia dan Inggris diambil dari
  `lang/{kode}.php` aplikasi.
- Opsional: `ext-gd` untuk memproses gambar, `ext-zip` dan `ext-xmlreader`
  untuk XLSX, `ext-zlib` untuk PDF yang lebih kecil.

Halaman bawaan yang baru (tombol bahasa, foto profil yang diperkecil) ada di
skeleton, jadi **tidak muncul** lewat `composer update`.

## Dari 1.0.x

Ikuti langkah di bawah dengan `"exora/exora": "^1.3"`. Cadangkan database
sebelum mulai.

### 1. Wajib

**PHP 8.3 atau lebih baru.** Cek dengan `php -v`.

Di `composer.json` proyek:

```json
"require": {
    "php": "^8.3",
    "exora/exora": "^1.3"
}
```

```bash
composer update exora/exora
php exora view:clear
```

### 2. Periksa sebelum dipakai di server

**"Ingat saya".** Bila aplikasi memanggil `login()` atau `attempt()` dengan
`remember = true`, buat tabel `remember_tokens` dulu, atau login gagal dengan
error database:

```bash
php exora make:migration create_remember_tokens_table
```

```php
Schema::create('remember_tokens', function (Blueprint $table): void {
    $table->id();
    $table->integer('user_id')->index();
    $table->string('token_hash')->unique();
    $table->string('password_hash');
    $table->integer('expires_at')->index();
});
```

```bash
php exora migrate
```

**Antrian.** Job yang belum selesai setelah `retry_after` (bawaan 90 detik)
diberikan lagi ke worker lain. Bila ada job yang lebih lama, naikkan di
`config/queue.php`. Job yang tersangkut sejak sebelum upgrade juga akan
dijalankan lagi; periksa tabel `jobs` lebih dulu.

**Nama fungsi.** Framework kini menyediakan `__()`, `storage()`, dan
`mailer()`. Hapus atau ganti nama fungsi global proyek yang sama.

**Guard sendiri.** `SessionStoreAdapter::REMEMBER_KEY` dihapus, dan
`rememberUser()` kini menerima token, bukan ID user.

**Halaman error.** Bila `resources/views/errors/{status}.exo.php` ada, file
itu sekarang dipakai.

### 3. Disarankan

Tanpa langkah ini aplikasi tetap jalan, tetapi `install`, `doctor`,
`storage()`, dan `mailer()` belum tersedia.

`bootstrap/app.php`:

```php
<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Exora\Core\Application;
use Exora\Core\DefaultProviders;

require __DIR__ . '/../vendor/autoload.php';

$app = new Application(dirname(__DIR__));
$app->registerProviders([...DefaultProviders::all(), AppServiceProvider::class]);
$app->bootstrap();

return $app;
```

`exora` (command buatan sendiri dimasukkan ke `console([...])`):

```php
#!/usr/bin/env php
<?php

declare(strict_types=1);

use Exora\Console\Kernel;

$app = require __DIR__ . '/bootstrap/app.php';

exit((new Kernel($app))->console()->run());
```

Untuk middleware `guest`, tambahkan alias di `public/index.php`:

```php
'guest' => \Exora\Auth\Middleware\RedirectIfAuthenticated::class,
```

Untuk file dan email, salin `config/filesystems.php` dan `config/mail.php` dari
[skeleton](https://github.com/Ex-Lord-Ryu/Exora-Skeleton).

Lalu jalankan `php exora doctor`.

### Halaman auth dan dasbor

Halaman bawaan 1.2.0 (daftar, masuk, dasbor, profil) ada di skeleton, bukan di
framework, jadi **tidak muncul** lewat `composer update`. Cara termudah
melihatnya: buat proyek baru, lalu salin file yang diperlukan.
