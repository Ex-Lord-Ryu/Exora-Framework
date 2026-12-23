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
- Cookie `HttpOnly`, `SameSite`, `Secure` saat HTTPS.
- Middleware global: `StartSession`, `VerifyCsrfToken`.

## CSRF

- Form: `{!! csrf_field() !!}` (field `_token`).
- Header: `X-CSRF-TOKEN` / `X-XSRF-TOKEN`, atau cookie `XSRF-TOKEN`.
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
$limiter = new \Exora\Auth\RateLimiter();
if ($limiter->tooManyAttempts($key, 5)) { ... }
$limiter->hit($key, 60);
```
