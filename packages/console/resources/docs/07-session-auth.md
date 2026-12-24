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
