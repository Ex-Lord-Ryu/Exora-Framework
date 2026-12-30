# Session, CSRF, Auth

## Session

```php
session()->put('cart', $items);
session('cart');
session()->flash('status', 'Tersimpan');
session()->regenerate();       // setelah login
session()->invalidate();       // logout
```

- Driver `file` (default `storage/sessions`) dan `array` (tests).
- Cookie `HttpOnly`, `SameSite`. `Secure` otomatis saat HTTPS atau `APP_ENV=production`; paksa lewat `SESSION_SECURE`.
- Sesi berakhir di server setelah `lifetime` menit tanpa aktivitas; file lama dibersihkan berkala.
- Grup middleware `web` (`StartSession`, `VerifyCsrfToken`) berlaku untuk `routes/web.php`. Route API tidak punya session dan CSRF.

Juga: `session()->has('key')`, `pull('key')` (ambil lalu hapus), dan
`reflash()` (pertahankan pesan flash satu request lagi).

## CSRF

- Form: `{!! csrf_field() !!}` (field `_token`).
- Header: `X-CSRF-TOKEN` / `X-XSRF-TOKEN`. Token dari cookie tidak diterima.
- Method aman (GET/HEAD/OPTIONS) dilewati; token salah → `TokenMismatchException` (HTTP 419).
- Pengecualian path: `new VerifyCsrfToken($app, ['api/*'])`.

## Auth

```php
$guard = auth()->guard('session');
$guard->attempt(['email' => 'a@test.test', 'password' => 'secret']);
$guard->check(); $guard->user(); $guard->id();
$guard->logout();
auth('token')->user();           // Bearer token (kolom api_token, di-hash sha256)
```

- Middleware route: `auth` (session), `auth:token` (token), `guest` (hanya untuk yang belum login; yang sudah login dialihkan ke `auth.home`, default `/`).
- `Hash::make()` memakai Argon2id bila tersedia; `Hash::check()` verifikasi.
- `DatabaseUserProvider` menyediakan `create()`, `createToken()`, `retrieveById()`, `retrieveByToken()`.

### Ingat saya

`attempt($credentials, remember: true)` menaruh cookie `exora_remember` (HttpOnly) selama `auth.remember_days` hari (default 30), sehingga pengguna tetap masuk setelah session berakhir. Database hanya menyimpan hash token. Logout menghapus token perangkat itu, dan ganti password mematikan semuanya. Butuh tabel:

```php
Schema::create('remember_tokens', function (Blueprint $table): void {
    $table->id();
    $table->integer('user_id')->index();
    $table->string('token_hash')->unique();
    $table->string('password_hash');
    $table->integer('expires_at');
});
```

Daftarkan alias untuk proyek lama di `public/index.php`: `'guest' => \Exora\Auth\Middleware\RedirectIfAuthenticated::class`.

## Gate dan Policy

```php
gate()->define('edit-post', fn ($user, $post) => $user->id === $post->user_id);
gate()->policy(Product::class, ProductPolicy::class);
can('update', $product);
cannot('delete', $product);
```

Policy didaftarkan di `config/auth.php` (`policies`). Middleware `can:update,post` memeriksa ability terhadap parameter route.

Pada `Gate`: `allows()`, `denies()`, `forUser($user)` untuk memeriksa user lain,
dan `has('ability')`. Ability dari `define()` menang atas policy bila tidak ada
model yang diberikan.

## Rate limiting

```php
$limiter = app(\Exora\Auth\RateLimiter::class);
if ($limiter->hit($key, 60) > 5) { ... }   // hitung dulu, baru cek password
$limiter->clear($key);                    // setelah berhasil
```

Hitungan disimpan di `storage/rate-limits` (ubah lewat `auth.rate_limit_path`). Ambil dari container; `new RateLimiter()` hanya menghitung selama satu request.

## Policy

```bash
php exora make:policy Post     # app/Policies/PostPolicy.php
```

`App\Policies\PostPolicy` otomatis dipakai untuk `App\Models\Post`. Policy dengan
nama lain didaftarkan dengan `$gate->policy(Post::class, LainPolicy::class)`.

```php
$gate->authorize('update', $post);   // 403 bila tidak boleh
```

Tamu selalu ditolak, kecuali method-nya menerima `?Authenticatable`.

## Verifikasi email

Mati secara bawaan. Pada proyek berjenis "Dengan akun", nyalakan di `.env`
setelah email bisa dikirim (`MAIL_*`):

```
AUTH_VERIFY_EMAIL=true
```

Akun baru menerima tautan sekali pakai (berlaku 60 menit,
`auth.verification_minutes`) dan belum bisa membuka halaman ber-middleware
`verified`. Tautan hanya berlaku bila dibuka oleh pemilik akun yang sedang
masuk. Mengganti email membuatnya harus diverifikasi lagi; mereset kata sandi
lewat email langsung menandainya terverifikasi. Dengan driver `log`, tautannya
ada di `storage/logs`.

```php
Route::group(['middleware' => ['auth', 'verified']], function (): void {
    // hanya untuk email yang sudah diverifikasi
});
```

Saat `AUTH_VERIFY_EMAIL=false`, `verified` meloloskan semua orang. Permintaan
JSON dari akun belum terverifikasi dijawab 403.

**Menyalakannya pada aplikasi yang sudah punya pengguna:** akun lama dianggap
belum terverifikasi. Kalau tidak perlu diminta ulang:

```sql
UPDATE users SET email_verified_at = CURRENT_TIMESTAMP WHERE email_verified_at IS NULL;
```

**Proyek yang dibuat sebelum 1.4** tidak berubah dengan `composer update`. Untuk
memakainya, salin dari skeleton 1.4: migration
`create_email_verification_tokens_table`, `EmailVerificationController`,
`VerificationMail`, view `auth/verify`, route dan perubahan controller akun,
alias `verified` di `bootstrap/http.php`, dan tambahkan kolomnya:

```php
Schema::table('users', function (Blueprint $table): void {
    $table->timestamp('email_verified_at')->nullable();
});
```

## Verifikasi dua langkah (2FA)

Mati secara bawaan. Pada proyek berjenis "Dengan akun", nyalakan di `.env`
(`APP_KEY` harus terisi):

```
AUTH_TWO_FACTOR=true
```

Tiap pengguna lalu menyalakannya sendiri di halaman Keamanan: memindai QR
dengan aplikasi autentikator, memasukkan 6 angka, dan menyimpan 8 kode
cadangan. Setelah itu, password saja tidak cukup untuk masuk.

- Tiap kode hanya berlaku sekali, dan tebakan dibatasi 5 kali per 5 menit per akun.
- Rahasianya dienkripsi dengan `APP_KEY`. **Kalau `APP_KEY` diganti**, kode dari
  aplikasi tidak cocok lagi; hanya kode cadangan yang masih berlaku.
- Token API (`auth:token`) tidak meminta kode.
- Mengubah `AUTH_TWO_FACTOR` kembali ke `false` hanya menutup pendaftaran; akun
  yang sudah memakainya tetap diminta kode.
- Jam server harus tepat (selisih lebih dari 30 detik membuat kode ditolak).

Pengguna kehilangan ponsel **dan** kode cadangannya (pastikan dulu memang dia):

```bash
php exora two-factor:disable nama@contoh.com
```

Di kode: `Exora\Auth\TwoFactor` (`enabled`, `verify`, `disable`), dan
`$guard->validate($credentials)` memeriksa password tanpa memasukkan orangnya.
QR untuk keperluan lain: `Exora\Pdf\QrCode::svg($teks)`.

Proyek yang dibuat sebelum 1.4: salin dari skeleton 1.4 migration
`create_two_factor_secrets_table`, `TwoFactorChallengeController`,
`TwoFactorController`, view `auth/two-factor` dan `account/two-factor`, bagian
2FA di halaman Keamanan, route-nya, dan perubahan `LoginController` serta
`SecurityController`.

## Masuk dengan Google atau GitHub

Isi di `.env`, lalu tombolnya muncul sendiri di halaman masuk dan daftar:

```
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GITHUB_CLIENT_ID=
GITHUB_CLIENT_SECRET=
```

- **Google:** di Google Cloud Console buat "OAuth client ID" jenis "Web application". Isi "Authorized redirect URI" dengan `APP_URL/auth/google/callback`.
- **GitHub:** di Settings -> Developer settings -> OAuth Apps buat aplikasi baru. Isi "Authorization callback URL" dengan `APP_URL/auth/github/callback`.

`APP_URL` harus sama dengan alamat yang dibuka di browser (termasuk `127.0.0.1` atau `localhost`), karena sesi terikat pada alamat itu.

Aturannya:

- Pengunjung baru dengan email terverifikasi di layanan itu langsung mendapat akun.
- Email yang sama saja tidak membuka akun yang sudah ada. Penyambungan otomatis hanya bila email itu juga sudah diverifikasi di aplikasi ini; kalau belum, masuk dengan password lalu sambungkan dari halaman Keamanan.
- Autentikasi dua langkah tetap diminta.
- Mengganti password lewat "Lupa password?" memutus semua sambungan.

## Admin

Kolom `role` di tabel `users` berisi `user` atau `admin`. Admin pertama ditunjuk dari terminal:

```bash
php exora admin:add kamu@example.com
php exora admin:remove orang@example.com
```

Halaman di bawah `/admin` hanya untuk admin (middleware `admin`, dipakai setelah `auth`). `/admin/users` mencari pengguna, memberi atau mencabut peran admin, dan menghapus akun. Akun sendiri tidak bisa diubah dari sana, sehingga selalu ada admin.

Halaman admin untuk data sendiri:

```bash
php exora make:admin Product name:string price:integer
php exora migrate
```

Hasilnya model, migration, controller, halaman (cari, urutkan kolom, tambah, ubah, hapus), route di `routes/admin.php`, menu, dan test. Semuanya berkas biasa yang bisa diubah.

## Membatasi jumlah request

```php
Route::group(['middleware' => ['throttle:60,1']], function (): void {   // 60 kali per 1 menit
    Route::post('/api/contact', [ContactController::class, 'store']);
});
```

Hitungan `throttle` berdasarkan alamat IP, atau akun bila middleware `auth`
dijalankan lebih dulu. Header buatan pengirim tidak memengaruhinya.

Mengganti password (`updatePassword`) juga mematikan token API akun itu.

Setelah validasi gagal, isian lama disimpan tanpa password, PIN, OTP, token, dan
nomor kartu. Tambahkan nama lain lewat `app.dont_flash` di `config/app.php`.

## Peran dan izin

Satu akun punya satu peran (`users.role`). Izin per peran disimpan di tabel
`role_permissions`:

```
php exora role:grant cashier sales.view sales.create
php exora role:assign kasir@example.com cashier
php exora role:revoke cashier sales.create
php exora role:list
```

Nama izin langsung dipakai seperti ability biasa: `can('sales.create')`,
`@can('sales.create')`, `Gate::authorize('sales.create')`, atau middleware
`can:sales.create`. Peran `admin` memiliki semua izin, termasuk nama yang belum
pernah diberikan. Policy dan `Gate::define` tetap didahulukan.

## Token API dengan izin

```
php exora token:create ani@toko.test "Aplikasi kasir" --can=cars:read,sales:write --days=90
php exora token:list ani@toko.test
php exora token:revoke 3
```

```php
Route::get('/api/cars', [CarController::class, 'index'])->middleware('ability:cars:read');
```

`ability` memastikan tokennya sah dan punya izin itu. Tanpa `--can`, token boleh
semuanya. Dari kode: `app(\Exora\Auth\ApiTokens::class)->issue($userId, 'nama', ['cars:read'], 90)`.
Token tunggal di `users.api_token` tetap berlaku. Semua token mati saat password
diganti.

`ApiTokens` juga punya `of($userId)` (daftar token), `revoke($id)`, dan
`revokeAll($userId)`.

## Konfirmasi password

```php
Route::get('/laporan/gaji', [ReportController::class, 'salary'])->middleware(['auth', 'confirm']);
```

Pengguna diminta mengetik password lagi, berlaku `auth.confirm_minutes` menit.
Formulir yang dikirim saat konfirmasi habis harus dikirim ulang.

## Link bertanda tangan

```php
$link = signed_url('/invoice/7', ['copy' => 1], 60); // berlaku 60 menit

Route::get('/invoice/{id}', [InvoiceController::class, 'show'])->middleware('signed');
```

Path atau query yang diubah ditolak (403). Tanda tangannya memakai `APP_KEY`.

## Akun dari terminal dan menutup pendaftaran

```
php exora user:create ani@toko.test "Ani" --role=admin
```

`AUTH_REGISTRATION=false` menutup `/register`. `auth.account_attempts` (20)
membatasi salah password per akun dalam 15 menit, dari alamat mana pun; reset
password membukanya lagi. Session berakhir 7 hari setelah login
(`session.absolute_lifetime`, 0 = tanpa batas).
