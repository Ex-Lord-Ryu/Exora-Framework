# Dokumentasi Proyek

Semua dokumentasi proyek ada di folder `docs/`. Pengecualian hanya `README.md`, `AGENTS.md`, dan `CHANGELOG.md` di root.

## Aturan dasar

- Nama file huruf kecil dengan tanda hubung (`fitur-login.md`, bukan `FiturLogin.md`).
- Catatan keputusan di `05-keputusan/` diberi nomor urut empat digit (`0001-pakai-mysql.md`).
- Perbarui file yang sudah ada sebelum membuat file baru, lalu cantumkan file baru di daftar isi ini.
- `CHANGELOG.md` hanya berisi perubahan per versi: **Ditambah**, **Diubah**, **Diperbaiki**, **Dihapus**.
- Jalankan `php exora docs:check` (bisa dipakai di CI) untuk memeriksa lokasi, nama file, dan daftar isi.

## Daftar isi

- [Arsitektur](01-arsitektur/ringkasan.md)
- [Database](02-database/skema-awal.md)
- [API](03-api/endpoint.md)
- [Fitur](04-fitur/contoh-fitur.md)
- [Contoh PDF dan Excel](04-fitur/pdf-dan-excel.md)
- [Keputusan](05-keputusan/0001-pakai-sqlite.md)
