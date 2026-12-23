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

- Middleware route: `auth` (session), `auth:token` (token).
- `Hash::make()` memakai Argon2id bila tersedia; `Hash::check()` verifikasi.
- `DatabaseUserProvider` menyediakan `create()`, `createToken()`, `retrieveById()`, `retrieveByToken()`.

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
