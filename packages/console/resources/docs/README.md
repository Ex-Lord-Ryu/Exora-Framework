# Exora Framework 1.4 — Panduan

Dokumentasi resmi framework Exora, disertakan sesuai versi paket sehingga update framework tidak menimpa `docs/` milik aplikasi Anda.

## Daftar isi

- [Memulai](01-memulai.md) — instalasi, struktur proyek, menjalankan aplikasi
- [Routing dan HTTP](02-routing-http.md) — route, controller, request, response, middleware, error
- [Container dan Config](03-container-config.md) — container, service provider, config, env, log
- [Database dan ORM](04-database-orm.md) — query builder, schema, migration, model, relasi
- [View](05-view.md) — template `.exo.php`
- [Validation](06-validation.md) — rule, pesan, custom rule
- [Session, CSRF, Auth](07-session-auth.md) — session, CSRF, guard, gate, policy, rate limit
- [Cache, Queue, Scheduler](08-cache-queue-scheduler.md)
- [AI SDK](09-ai.md) — provider, agent, tool, structured output, percakapan
- [Frontend](10-frontend.md) — client TypeScript dan adapter SPA
- [Console](11-console.md) — daftar perintah `php exora`, generator, dan vibe coding
- [Testing dan Kualitas](12-testing.md) — PHPUnit, PHPStan, benchmark
- [File dan Email](13-storage-mail.md) — disk lokal dan S3, email, notifikasi
- [PDF](14-pdf.md) — `Pdf::make()` tanpa Dompdf, atau dari view dengan Dompdf
- [Excel dan CSV](15-excel.md) — desain, PivotTable, merapikan file, dan impor tanpa pustaka tambahan
- [Instalasi dan pemeriksaan](16-install.md) — `install`, `doctor`, `storage:link`, `db:seed`
- [Upgrade](17-upgrade.md) — dari 1.3.x, 1.2.x, dan 1.0.x
- [Bahasa](18-languages.md) — pilihan bahasa dan `lang:add`, `lang:check`, `lang:translate`
- [Gambar](19-images.md) — perkecil dan simpan ulang unggahan

## Prinsip

- **Ringan** — inti hanya bergantung pada PHP, Composer, dan interface PSR.
- **Familiar** — Route, Controller, Model, Migration, Validation terasa seperti Laravel.
- **Modular** — di luar inti, semua fitur paket terpisah (`exora/*`).
- **Eksplisit** — sedikit magic, mudah ditelusuri saat debugging.
- **AI-ready** — `exora/ai` adalah modul resmi yang opsional.
