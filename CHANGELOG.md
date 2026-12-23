# Changelog

Semua perubahan penting Exora Framework dicatat di file ini.

Format mengikuti [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) dan [Semantic Versioning](https://semver.org/). Gunakan hanya bagian **Ditambah**, **Diubah**, **Diperbaiki**, dan **Dihapus**.

## [1.0.0] - 2026-12-23

### Ditambah

- **Fondasi (Fase 0–1):** monorepo `exora/*`, PHPUnit 11, PHPStan level 8, php-cs-fixer PSR-12, CI GitHub Actions, `exora/core` (Container, Config, Env, Events, Log, Crypto, Support) dan `exora/http` (Request/Response PSR-7, Router, Middleware, Exception Handler).
- **Data (Fase 2):** `exora/database` (Connection, Query Builder, Schema Builder, Migrator, Seeder, Model Active Record, relasi, eager loading) dan `exora/console` (CLI, generator, `migrate`, `route:list`, `config:cache`, `view:clear`, `key:generate`).
- **Web (Fase 3):** `exora/view`, `exora/validation`, `exora/session` (session + CSRF), `exora/auth` (guard, Gate, Policy, RateLimiter, Hash, Encrypter libsodium).
- **AI (Fase 4):** `exora/ai` — provider Anthropic dan OpenAI-compatible, streaming SSE, tool calling, structured output, percakapan, fake provider.
- **Pendukung (Fase 5):** `exora/cache`, `exora/queue` (sync/database, retry, backoff, failed jobs), `exora/scheduler` (`schedule:run`).
- **Frontend (Fase 6):** `@exora/client` (HTTP client + SSE), `@exora/adapter-core`, `@exora/react`, `@exora/vue`, `@exora/svelte`, kontrak halaman `inertia()` di sisi server.
- **Rilis (Fase 7):** skeleton proyek baru, `php exora new`, `php exora docs:check`, benchmark, dokumentasi framework di `packages/console/resources/docs/`.
- Contoh aplikasi: `examples/hello-world`, `examples/crud`, `examples/web`, `examples/ai-chat`, `examples/jobs`.

### Diubah

- Versi paket PHP dan JavaScript dinaikkan ke `1.0.0`.

### Diperbaiki

- Controller kini di-resolve lewat container sehingga constructor DI berfungsi.
- `Application::registerProviders()` menerima beberapa provider sekaligus (variadic).
- Cache TTL `0`/negatif langsung kedaluwarsa.
- Soft-delete write path memakai `withTrashed()` sehingga restore/force-delete bekerja.
- `BelongsToMany::attach()` menangani id skalar dengan benar.
