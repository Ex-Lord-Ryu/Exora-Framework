# Memulai

## Kebutuhan

- PHP 8.2+ dengan ekstensi `pdo`, `pdo_sqlite` (atau `pdo_mysql`), `mbstring`, `sodium`, `curl`, `json`
- Composer 2
- Node.js 20+ (hanya untuk frontend JavaScript)

## Membuat proyek baru

```
php exora new my-app
cd my-app
composer install
php exora migrate
php exora serve
```

`php exora new` menyalin `skeleton/`, membuat `.env` dengan `APP_KEY` acak, dan menambahkan repository Composer path ke folder `packages/` framework.

## Struktur proyek

```
my-app/
  app/
    Http/Controllers/
    Http/Middleware/
    Models/
    Providers/
    Ai/Agents/
    Ai/Tools/
  bootstrap/app.php
  config/
  database/migrations/
  public/index.php
  resources/views/
  resources/js/
  routes/web.php, api.php, console.php
  storage/
  tests/
  docs/
  AGENTS.md
  CHANGELOG.md
  .env
  exora
```

## Alur request

```
public/index.php
  -> Application (bootstrap, load config)
  -> Service Provider: register(), lalu boot()
  -> HttpKernel
  -> Middleware global
  -> Router (cocokkan route)
  -> Middleware route
  -> Controller / Closure
  -> Response -> kirim -> terminate()
```
