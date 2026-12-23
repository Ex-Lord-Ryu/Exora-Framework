# Memulai

## Kebutuhan

- PHP 8.3+ dengan ekstensi `pdo`, `pdo_sqlite` (atau `pdo_mysql`), `mbstring`, `sodium`, `curl`, `json`, `fileinfo`
- Composer 2
- Node.js 20+ (hanya untuk frontend JavaScript)

## Membuat proyek baru

```
composer create-project exora/app my-app
cd my-app
php exora migrate
php exora serve
```

`php exora new my-app` melakukan hal yang sama. Dari checkout framework, `new` menyalin `skeleton/` dan membuat `.env` dengan `APP_KEY` acak; tambahkan `--dev` agar proyek memakai checkout tersebut, lalu jalankan `composer install`.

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
