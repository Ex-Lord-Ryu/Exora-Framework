# Exora Framework

Ringan, familiar, modular — framework PHP 8.2+ dengan rasa API seperti Laravel dan siap untuk aplikasi berbasis AI.

## Paket

| Paket | Isi |
| --- | --- |
| `exora/core` | Container, Config, Env, Events, Log, Crypto, Support |
| `exora/http` | Request, Response, Router, Middleware, Exception Handler |
| `exora/console` | CLI `php exora`, generator, dan command |
| `exora/database` | Connection, Query Builder, Schema, Migration, ORM |
| `exora/view` | Template `.exo.php`, layout, component, adapter halaman SPA |
| `exora/validation` | Rule string, custom rule, pesan id/en |
| `exora/session` | Session file/array, cookie aman, CSRF |
| `exora/auth` | Session guard, token guard, Gate, Policy, RateLimiter |
| `exora/cache` | Store file/array, remember, lock |
| `exora/queue` | Driver sync/database, retry, backoff, failed jobs |
| `exora/scheduler` | Jadwal cron, withoutOverlapping |
| `exora/ai` | Provider Anthropic & OpenAI-compatible, agent, tool, structured output |
| `@exora/client` | HTTP client TypeScript + SSE |
| `@exora/adapter-core`, `@exora/react`, `@exora/vue`, `@exora/svelte` | Adapter SPA |

## Mulai cepat

```
php exora new my-app
cd my-app
composer install
php exora migrate
php exora serve
```

Atau jalankan salah satu contoh di `examples/` (`hello-world`, `crud`, `web`, `ai-chat`, `jobs`).

## Dokumentasi

- Panduan framework: `packages/console/resources/docs/README.md`
- Acuan awal: `docs/Exora Framework — Kerangka Awal.md`

## Pengembangan

```
composer test        # PHPUnit
composer analyse     # PHPStan level 8
composer cs:check    # PSR-12
npm test             # Vitest (client + adapter)
npm run typecheck    # TypeScript
npm run build        # build paket JS
php benchmark/run.php
php exora new my-app # proyek baru dari skeleton (di dalamnya: php exora docs:check)
```

## Lisensi

Privat untuk saat ini; rencana pindah ke MIT setelah stabil.
