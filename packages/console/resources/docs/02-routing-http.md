# Routing dan HTTP

## Route

```php
use Exora\Http\Router\Router;

$router->get('/users/{user}', [UserController::class, 'show'])
    ->name('users.show')
    ->middleware('auth')
    ->where('user', '[0-9]+');

$router->post('/users', [UserController::class, 'store']);
$router->put('/users/{id}', [UserController::class, 'update']);
$router->patch('/users/{id}', [UserController::class, 'update']);
$router->delete('/users/{id}', [UserController::class, 'destroy']);

$router->group(['prefix' => 'api', 'name' => 'api.', 'middleware' => ['auth']], function (Router $router): void {
    $router->apiResource('posts', PostController::class);
});
```

- `Route::get()` (`use Exora\Http\Route;`) sama dengan `$router->get()`; pakai yang mana saja di file route.
- Parameter opsional: `/posts/{page?}` dengan `->defaults(['page' => '1'])`.
- Constraint: `->where('id', '[0-9]+')`.
- Named route: `route('users.show', ['user' => 5])` atau `$router->url(...)`.
- `apiResource` membuat index/store/show/update/destroy (tanpa create/edit).
- Method spoofing: form POST dengan field `_method=PUT|PATCH|DELETE`.

## Request

```php
$request->input('name');
$request->query('page', 1);
$request->file('avatar');          // UploadedFileInterface|null
$request->header('X-Api-Key');
$request->bearerToken();
$request->isJson();
$request->expectsJson();
$request->validate(['email' => 'required|email']);
$request->only('name', 'email');
$request->all();
```

Lainnya: `has('q')`, `except(['_token'])`, `fullUrl()`, `isMethod('post')`,
`userAgent()`, `ajax()`, dan `wantsJson()`. Route: `Route::any()` untuk semua
method, `Route::match(['GET', 'POST'], ...)` untuk beberapa. Parameter bertipe
`int` atau `float` yang tidak cocok dengan alamatnya menjadi 404.

## Response

```php
return ['ok' => true];                          // otomatis JSON
return 'Hello';                                 // HTML
return view('home', ['name' => 'Exora']);       // View
return response()->json(['ok' => true], 201);
return response()->noContent();
return redirect('/products');
return redirect()->route('users.show', ['user' => 5]);
return Response::eventStream($chunks);          // SSE text/event-stream
```

`response()`, `redirect()`, `route()` adalah helper global.

## Middleware

```php
final class TagMiddleware
{
    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        return $next($request)->withHeader('X-Tag', 'yes');
    }
}

$kernel->aliasMiddleware(['tag' => TagMiddleware::class]);
$kernel->pushMiddleware(StartSession::class);     // global
```

Alias dengan parameter: `->middleware('can:update,post')` — parameter diteruskan ke constructor setelah container.

## Error

- `Exora\Http\Exception\Handler` menangani HTML, JSON, dan CLI.
- `APP_DEBUG=true` menampilkan pesan + trace; produksi menyembunyikan detail.
- `NotFoundHttpException` (404), `MethodNotAllowedHttpException` (405 + header Allow),
  `ValidationException` (422 JSON / redirect + flash untuk web), `RateLimitExceededException` (429).
- Untuk web, `AuthenticationException` mengarahkan ke `auth.login` (default `/login`).

## Header keamanan

Setiap response mendapat `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`,
`Referrer-Policy`, dan `Content-Security-Policy` yang longgar. Di production
lewat HTTPS juga `Strict-Transport-Security`. Header yang sudah diisi response
tidak ditimpa.

Ubah di `config/security.php`:

```php
return [
    'headers' => [
        'X-Frame-Options' => null,   // matikan satu header
        'Content-Security-Policy' => "default-src 'self'",
    ],
    'hsts' => 31536000,              // 0 = jangan kirim HSTS
];
```

File di `public/` dikirim oleh web server, jadi headernya diatur di sana.

## CORS

Situs lain **tidak bisa** memanggil API dari browser sampai domainnya
disebutkan di `.env`:

```bash
CORS_ORIGINS=https://app.example.com,https://admin.example.com
```

Pengaturan lengkap ada di `config/cors.php`. `*` berarti semua situs, dan tidak
pernah disertai cookie.

## route:cache

```bash
php exora route:cache   # setiap deploy, dan setiap route berubah
php exora route:clear
```

Semua route ditulis ke `bootstrap/cache/routes.php`, lalu file route tidak
dibaca lagi. **Route yang baru tidak terlihat sampai `route:cache` diulang**,
jadi jangan dipakai saat mengembangkan.

Syaratnya: setiap route menunjuk `[Controller::class, 'method']` (bukan
closure), dan `bootstrap/http.php` mendaftarkan route lewat `load()`. Proyek yang
dibuat sebelum 1.4 perlu mengubahnya:

```php
$router->load(__DIR__ . '/cache/routes.php', function () use ($router): void {
    $router->group(['middleware' => ['web']], function () use ($router): void {
        require __DIR__ . '/../routes/web.php';
    });
    require __DIR__ . '/../routes/api.php';
});
```

## Memanggil layanan lain

```php
use Exora\Http\Client\Http;

$kurs = Http::get('https://api.example.com/rates', ['base' => 'IDR'])->throw()->json('rates.USD');
Http::withToken($token)->timeout(10)->post($url, ['total' => 150000]);
Http::asForm()->post($url, $data);
Http::baseUrl('https://api.example.com')->retry(3, 500)->get('orders');
```

- Jawaban: `status()`, `successful()`, `failed()`, `body()`, `json('a.b')`,
  `header()`. `throw()` melempar `RequestException` untuk 4xx dan 5xx.
- Server tidak terjangkau atau terlalu lama (bawaan 30 detik):
  `ConnectionException`.
- Redirect **tidak** diikuti, kecuali `followRedirects()`.
- `retry()` tidak mengulang `POST`/`PATCH`, karena yang pertama mungkin sudah
  sampai. Tambahkan `evenPost: true` bila aman.
- **Jangan menyusun alamat dari isian pengunjung**: server Anda akan membuka apa
  pun yang mereka sebut, termasuk alamat internal.

Di test, tidak ada yang keluar dari komputer:

```php
$fake = Http::fake(['https://api.example.com/*' => ['ok' => true]]);
// ... jalankan kode ...
$fake->sent();   // method, url, headers, body
Http::reset();
```

Permintaan yang tidak cocok dengan pola mana pun melempar error. Beri pola `*`
bila sisanya boleh dijawab apa saja: `Http::fake(['*' => 200, ...])` (taruh paling akhir).

## Kembali ke halaman sebelumnya

```php
return redirect()->back('/keranjang');
```

Hanya alamat di situs ini yang diikuti. `Referer` dari situs lain, atau yang kosong, diganti dengan alamat cadangan.
