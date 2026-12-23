# Changelog

Semua perubahan penting proyek ini dicatat di file ini.

Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versi mengikuti [Semantic Versioning](https://semver.org/).
Gunakan hanya bagian **Ditambah**, **Diubah**, **Diperbaiki**, dan **Dihapus**.

## [0.2.0] - 2026-12-23

### Diubah

- Membutuhkan `exora/exora` 1.0.1.
- Route web memakai grup middleware `web` (session + CSRF); route API tidak.
- Lisensi `MIT`.

### Diperbaiki

- Folder `storage/` tersedia sejak proyek dibuat.
- Tabel antrian dibuat lewat migration.

## [0.1.0] - 2026-12-23

### Ditambah

- Struktur aplikasi awal Exora: routing web dan API, view `.exo.php`, session + CSRF, validation, auth, cache, queue, scheduler, dan AI SDK.
- Dokumentasi proyek di `docs/`.
