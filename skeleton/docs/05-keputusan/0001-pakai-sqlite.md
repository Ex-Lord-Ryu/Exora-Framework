# 0001 — Pakai SQLite dulu

## Status

Diterima

## Konteks

Proyek baru perlu berjalan tanpa server database terpisah.

## Keputusan

Default proyek memakai SQLite. MySQL/MariaDB didukung lewat konfigurasi `DB_CONNECTION=mysql` tanpa mengubah kode aplikasi.

## Konsekuensi

- Pengembangan lokal cepat dan tidak butuh layanan tambahan.
- Sebagian `ALTER TABLE` SQLite terbatas; perubahan skema kompleks sebaiknya direncanakan di migration baru.
