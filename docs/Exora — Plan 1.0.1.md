# Exora — Plan 1.0.1

Turunan dari `Exora — Rencana Pengembangan.md`. Cakupan: hanya 1.0.1. Rilis 1.1.0 ke atas menyusul.

Baseline (23 Desember 2026, PHP 8.2.12): 234 test PHP, 21 test JS, PHPStan level 8, dan cek format lulus.

## Cara kerja

Tiap item: tulis test yang gagal, perbaiki, pastikan lulus. Terakhir, buat proyek baru dari nol.

## Urutan

| Tahap | Item | Perbaikan |
| --- | --- | --- |
| 1. Proyek baru bisa jalan | F1 | `storage/` beserta `.gitkeep` di skeleton |
| | F2 | Hapus pembuatan tabel saat boot; sediakan migration `jobs` |
| | F3 | Grup middleware `web` dan `api`; `/api/*` selalu dibalas JSON |
| | F4 | Handler memakai logger; 419 tidak dicatat sebagai error 500 |
| 2. Keamanan | K1 | Rate limiter disimpan di file dengan `flock` (atomik) |
| | K2 | Sesi kedaluwarsa di server, ID tak dikenal diganti, gc berkala |
| | K3 | CSRF hanya dari header atau `_token` |
| | K4 | Cookie `Secure` otomatis saat HTTPS atau produksi |
| 3. AI dan upload | A1 | Tool yang butuh konfirmasi ditolak jika tidak ada callback |
| | A3 | Error tool: pesan umum ke model, detail ke log |
| | A2 | Contoh `ai-chat` menyimpan pemilik percakapan |
| | A4 | `image` dan `mimes` memeriksa isi file; `svg` bukan gambar |
| 4. Rilis | I1, I2 | `new` memakai `composer create-project`; repository `path` hanya dengan `--dev` |
| | I3, I4 | Lisensi `MIT`, README diperbarui |
| | CI | Skrip membuat proyek baru, memanggil `/` dan sebuah POST API |
| | | Versi 1.0.1, `CHANGELOG.md`, dokumentasi |

## Keputusan yang dipakai

- Perubahan perilaku F2 dan F3 masuk 1.0.1 (saran dokumen rencana).
- `composer create-project` untuk rilis publik (saran dokumen rencana).
- `skeleton/` di framework **tidak dihapus**. Dipakai untuk `--dev` dan CI, jadi perubahannya disalin ke `Exora-Skeleton`.

## Masih perlu diputuskan

- Apakah `skeleton/` di framework nantinya dihapus, supaya skeleton hanya dirawat di `Exora-Skeleton`.
- `exora/exora` dan `exora/app` harus terbit di Packagist sebelum `composer create-project` bisa dipakai.

## Status (23 Desember 2026)

Semua item di tabel sudah dikerjakan, belum di-commit.

Lulus di Windows, PHP 8.2.12 dan 8.4.29: PHPUnit, PHPStan level 8, cek format, Vitest, dan `scripts/e2e-new-project.sh`.

Belum:

- CI di GitHub (Linux, PHP 8.2 sampai 8.4) belum dijalankan.
- `composer create-project` dari Packagist belum bisa diuji.

Ditemukan di luar cakupan: `@exora/client` membaca cookie `XSRF-TOKEN`, tetapi server tidak pernah mengirimnya. Untuk 1.1.0 atau tambahan 1.0.1.
