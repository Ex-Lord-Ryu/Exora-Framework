# Exora guide for AI assistants

Written by `php exora vibe:enable` from the installed version. Do not edit it; run the command again after `composer update`.

The full documentation of this version is in `vendor/exora/exora/packages/console/resources/docs/` (`README.md` there lists the topics). It is written in Indonesian. Read the topic you need instead of guessing.

## Commands

`php exora <command>`:

{{ commands }}

## Look before you write

An MCP server `exora` (in `.mcp.json`, started by `php exora vibe:mcp`) answers from the running project, read-only: `list_routes`, `database_schema`, `config` (secrets hidden), and `recent_errors`. Use these instead of guessing, and instead of opening `.env` or the database.

## Checkpoints

Before changing files for a task, run `php exora vibe:checkpoint "short name of the task"`. The developer can then take the files back with `php exora vibe:undo`. It restores files only, never the database. Do not run `vibe:undo` yourself unless the developer asks.

## Where things go

| What | Where |
| --- | --- |
| Web routes (session and CSRF) | `routes/web.php` |
| API routes (neither) | `routes/api.php` |
| Controllers, middleware, form requests | `app/Http/` |
| Models | `app/Models/` |
| Policies, jobs, commands, notifications | `app/Policies/`, `app/Jobs/`, `app/Console/Commands/`, `app/Notifications/` |
| Migrations, seeders, factories | `database/` |
| Views (`.exo.php`) | `resources/views/` |
| Settings | `config/*.php`; only these files call `env()` |
| Translations | `lang/{code}.php` |
| Tests | `tests/`, extending `Tests\TestCase` |

For a new list with add, edit, and delete pages, start with `php exora make:crud Product name:string price:decimal` (or `make:admin`, which also takes `state:choice:new,sold`, `branch:belongs`, and a model that already exists), then change what it wrote.

## Patterns

```php
// routes/web.php
use Exora\Http\Route;

Route::group(['middleware' => ['auth']], function (): void {
    Route::resource('products', \App\Http\Controllers\ProductController::class, ['except' => ['show']]);
});
```

```php
// A controller. Exora\Http\Request, Exora\Http\Response, Exora\View\View.
public function index(): View
{
    return view('products.index', ['products' => Product::query()->orderBy('id', 'desc')->paginate(15)]);
}

public function store(Request $request): Response
{
    $data = validate($request->only('name', 'price'), [
        'name' => 'required|string|max:100',
        'price' => 'required|numeric',
    ]);
    Product::create($data);          // needs $fillable on the model
    session()->flash('status', __('Saved.'));

    return Response::redirect('/products');
}
```

- One row: `Product::findOrFail($id)` (answers 404 by itself).
- A query without a model: `\Exora\Database\DB::table('products')->where('stock', '>', 0)->get()`.
- Views: `{{ '{{' }} $value }}` escapes; `@foreach`, `@if`, `@extends`, `@section`, `@include`. A form that posts needs `{!! csrf_field() !!}`; for PUT or DELETE add `@method('PUT')`.

## Not the same as Laravel

It looks alike, but check the docs before assuming. Among the differences:

- `selectRaw()` selects only what is written; add `select('*')` for the rest.
- Relations: `hasOne`, `hasMany`, `belongsTo`, `belongsToMany`, `morphOne`, `morphMany`, `morphTo`, `hasOneThrough`, `hasManyThrough`. A polymorphic relation takes the name only (`noteable`); there is no `morphToMany`.
- Collections have the common methods, not all of Laravel's. `DB::table(...)->get()` returns a plain array.
- One role per account (`users.role`); stored permissions are given with `php exora role:grant` and checked with `can()`.
- Page links: `{!! $rows->links() !!}`.
- Model events are closures or `Model::observe(...)`; queries fire none.
- `->change()` in a migration needs the whole column definition again.
- Errors after a redirect: `session()->getErrors()`, not an `$errors` bag object.

## Safety rules

- Validate every value that comes from a request before using it.
- Print with `{{ '{{' }} }}`. Use `{!! !!}` only for HTML this application built itself.
- Query with the builder or bound parameters, never by joining input into SQL.
- A record that belongs to someone needs a check that the signed-in user may touch it: `php exora make:policy`.
- Never build the address of an outgoing request from user input.
- Store uploads with `storage()->putFile()` or `Exora\Image\Image`, never under `public/` with the name the user sent.

## Built in: do not add a package for these

| Need | Use |
| --- | --- |
| HTTP client | `Exora\Http\Client\Http` |
| Email, notifications | `mailer()`, `notify()` |
| Cache, queue, scheduler | `cache()`, `dispatch()`, `routes/console.php` |
| Files, also S3 | `storage()` |
| Redis | `redis()` |
| Dates | `now()`, `today()`, `Exora\Core\Support\Date` |
| PDF, QR | `Exora\Pdf\Pdf`, `Exora\Pdf\QrCode` |
| Excel, CSV | `Exora\Excel\Excel` |
| AI in the application | `Exora\Ai\Agent` |

## Tests

`composer test` uses a temporary SQLite database, never the one in `.env`. Add a test in `tests/Feature/` for what you change: `$this->get('/path')`, `$this->post('/path', [...])` (after a `get` of a page with a form, for the CSRF token), `$this->actingAs($user)`, `$this->assertSessionHasErrors('name')`.
