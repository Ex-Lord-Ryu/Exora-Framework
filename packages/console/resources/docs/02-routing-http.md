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
