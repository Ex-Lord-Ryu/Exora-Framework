# Exora — Rencana 1.4.0: Installer dan Vibe Coding

24 Desember 2026 · status: **draf, menunggu persetujuan**

## Tujuan

- **Installer:** membuat proyek semudah `laravel new`: satu perintah, pertanyaan yang jelas, dan tidak buntu saat ada yang salah.
- **Vibe coding:** proyek Exora mudah dikerjakan bersama asisten AI, dengan pagar pengaman.

Contoh di dokumen ini adalah rancangan. Nama perintah masih bisa berubah. Aturan bahasa sama seperti 1.3.0: kode berbahasa Inggris, teks yang tampil mengikuti locale.

## Masalah yang memicu rencana ini

`php exora install` dengan MySQL, saat database `exora` belum ada:

```
Error: Could not connect to database [mysql] ... Unknown database 'exora'
Database belum ada. Buat dulu databasenya, atau perbaiki DB_DATABASE di .env.
Database belum ada. Buat dulu databasenya, atau perbaiki DB_DATABASE di .env.
DB_HOST [127.0.0.1]:
```

| Kekurangan                                               | Seharusnya                                                 |
| -------------------------------------------------------- | ---------------------------------------------------------- |
| Pengguna harus membuat database sendiri di aplikasi lain | Installer menawarkan untuk membuatnya                      |
| Petunjuk tercetak dua kali                               | Sekali saja                                                |
| Kelima pertanyaan diulang dari awal                      | Hanya yang salah, atau pilih tindakan                      |
| Tidak bisa ganti jenis database tanpa keluar             | Bisa kembali, termasuk ke SQLite                           |
| Setelah tiga kali gagal, langsung keluar                 | Ada jalan keluar yang jelas dan perintah untuk melanjutkan |

Yang sudah benar dan dipertahankan: koneksi dicoba **sebelum** ada file yang diubah atau dihapus.

## Bagian 1: installer

### Cara pakai

```bash
composer global require exora/installer   # sekali saja
exora new toko-saya
```

```
  Nama proyek       toko-saya
  Jenis proyek      1) Dengan akun   2) Tampilan saja   3) API
  Bahasa            1) Indonesia     2) English
  Database          1) SQLite   2) MySQL / MariaDB   3) PostgreSQL
  Buat repo Git?    (y/t)

  Database "toko_saya" belum ada. Buat sekarang? (y/t) y

  ✓ Database dibuat      ✓ Proyek diunduh
  ✓ Dependensi terpasang ✓ Migrasi dijalankan

  Selanjutnya:  cd toko-saya  &&  php exora serve
```

- Semua pertanyaan dijawab **sebelum** mengunduh.
- Sebelum mulai, periksa versi PHP, ekstensi, Composer, dan folder tujuan.
- Setiap jawaban punya opsi (`--preset`, `--db`, `--lang`, `--git`, `--strict`, `--no-interaction`), untuk CI dan asisten AI.
- Nama database diambil dari nama proyek, bukan selalu `exora`.
- `composer create-project exora/app` tetap didukung dan memakai pertanyaan yang sama.

### Saat koneksi gagal

```
  Database belum ada: toko_saya

  1) Buat database "toko_saya" (disarankan)
  2) Ganti nama database
  3) Ubah host, user, atau password
  4) Pakai SQLite saja
  5) Keluar, lanjutkan nanti dengan: php exora install
```

Database **hanya dibuat setelah pengguna setuju**, dan installer tidak pernah menghapus atau menimpa database yang sudah berisi.

### Batasan

- Di terminal Windows, PHP tidak bisa membaca tombol panah dengan andal. Menu memakai **angka**. Tombol panah dipertimbangkan hanya untuk Linux dan macOS.
- `exora` harus ada di `PATH` (folder bin global Composer). Panduan instalasi menjelaskannya untuk Windows dan Laragon.
- Packagist menerima satu paket per repositori, jadi `exora/installer` butuh repositori baru yang didaftarkan sekali.

## Bagian 2: vibe coding

**Mati secara bawaan**, diaktifkan per proyek, dan hanya berjalan saat `APP_ENV=local`.

```bash
php exora vibe:enable
php exora vibe:status
php exora vibe:disable
```

Installer menanyakannya juga: "Siapkan untuk asisten AI?"

### Lapis A: untuk asisten yang sudah dipakai (Claude Code, Cursor, dan sejenisnya)

Tanpa API key dan tanpa biaya tambahan dari Exora.

| Fitur                    | Fungsi                                                                                          |
| ------------------------ | ----------------------------------------------------------------------------------------------- |
| `AGENTS.md` yang lengkap | Perintah, konvensi, dan aturan keamanan Exora                                                   |
| Panduan sesuai versi     | Ringkasan API versi yang terpasang, supaya AI tidak menebak                                     |
| Server MCP lokal         | AI membaca daftar route, skema database, config tanpa rahasia, dan log error. **Hanya membaca** |

### Lapis B: perintah bawaan (butuh API key, lewat `exora/ai`)

```bash
php exora vibe "buat CRUD produk dengan nama, harga, dan stok"
php exora vibe:undo
```

1. AI menyusun rencana dan daftar file.
2. Programmer melihat perbedaannya, lalu menyetujui atau menolak.
3. Sebelum menulis, dibuat checkpoint.
4. Perubahan diterapkan, lalu test dijalankan.

### Pagar pengaman

- Di produksi selalu ditolak.
- AI tidak membaca `.env` dan tidak mengirim isi data pengguna ke provider.
- Hanya boleh menulis di dalam folder proyek; `vendor/` dan `.env` tertutup.
- Migrasi, hapus file, dan pemasangan paket selalu minta konfirmasi.
- `vibe:undo` mengembalikan **file saja**, bukan isi database.

## Bagian 3: `strict_types` jadi pilihan

`declare(strict_types=1);` berlaku **per file**, dan PHP tidak punya pengaturan untuk menyalakannya sekaligus. Menyisipkannya diam-diam saat file dimuat akan mengacaukan nomor baris error, debugger, dan PHPStan.

Karena itu installer yang menanyakannya:

```
  Mode ketat? (PHP menolak jenis data yang tidak pas)   (y/t) [t]
```

- **Bawaan: tidak.** File aplikasi tidak memakai baris itu, seperti Laravel. Opsinya `--strict`.
- Bila ya, file skeleton dan semua hasil `make:*` memakainya. Pilihan disimpan di proyek, supaya `make:*` mengikuti.
- Kode framework **selalu** memakainya.
- Proyek lama tidak berubah.

Tanpa mode ketat, `"12.5"` yang dikirim ke parameter `int` menjadi `12` dengan peringatan saja. Karena itu skeleton dan `make:crud` selalu memvalidasi isian (`integer`, `numeric`) sebelum dipakai, dan panduan menjelaskannya.

## Bagian 4: pelengkap framework

Semua dibuat sendiri, tanpa dependensi Composer baru.

| Bidang | Fitur | Catatan |
| --- | --- | --- |
| Generator | `make:crud` | Model, migration, controller, view, route, dan test; isian selalu divalidasi |
| Generator | `make:request`, `make:policy`, `make:test`, `make:command` | |
| Keamanan | Header keamanan bawaan, CORS untuk API | CORS tertutup sampai domain disebutkan |
| Akun | Verifikasi email | Tautan sekali pakai, berbatas waktu |
| Akun | 2FA (kode 6 angka dari aplikasi autentikator) | QR memakai pembuat QR 1.3.0; ada kode cadangan |
| Operasional | `down` / `up` | Halaman perbaikan, dengan jalan masuk rahasia untuk admin |
| Operasional | `route:cache` | Route berbentuk closure tidak bisa di-cache |
| Operasional | `db:backup` | Memakai `mysqldump` / `pg_dump`; SQLite disalin langsung |
| Integrasi | HTTP client | Di atas `curl`, dengan versi palsu untuk test |
| Integrasi | Notifikasi | Lewat email dan database |
| Integrasi | Redis untuk cache, antrian, session | Butuh server Redis; ekstensi `redis` opsional |
| Integrasi | Disk S3 | Juga layanan yang kompatibel, seperti MinIO |
| Kenyamanan | `tinker` | Di Windows tanpa riwayat tombol panah |
| Kenyamanan | Factory data contoh, pembantu tanggal | |

Fitur akun hanya muncul pada proyek berjenis "Dengan akun", dan **mati sampai diaktifkan** (verifikasi email, 2FA).

## Tahapan

Tiap tahap satu commit di branch `release/1.4.0`, dirilis sekaligus.

**Installer**

1. Perbaikan installer: buat database, pesan sekali, ulangi hanya yang salah, ganti jenis database.
2. Alur pertanyaan baru: nama database, bahasa, Git, mode ketat, semua opsi.
3. `exora/installer`: `exora new`, pemeriksaan awal, repositori baru.

**Pelengkap framework**

4. Generator: `make:request`, `make:policy`, `make:test`, `make:command`, factory.
5. `make:crud`.
6. Header keamanan, CORS, `down` / `up`.
7. `route:cache`, `db:backup`, pembantu tanggal, `tinker`.
8. HTTP client dan notifikasi.
9. Verifikasi email.
10. 2FA.
11. Redis.
12. Disk S3.

**Vibe coding** (di akhir, supaya panduan untuk AI mencakup semua fitur di atas)

13. `vibe:enable/disable/status`, `AGENTS.md`, panduan untuk AI.
14. Server MCP lokal, hanya membaca.
15. Checkpoint dan `vibe:undo`.
16. `php exora vibe "..."` dengan persetujuan perubahan.

**Rilis**

17. Dokumentasi, `CHANGELOG.md`, uji upgrade dari 1.3.0.

## Cara memastikan hasilnya benar

- CI menjalankan server Redis dan MinIO untuk menguji tahap 11 dan 12.
- Sebelum push, urutan CI dijalankan di Linux lewat Docker.
- 2FA diuji dengan data uji resmi (RFC 6238) dan sekali dengan aplikasi autentikator sungguhan.
- Test otomatis untuk tiap alur, termasuk semua jalur gagal koneksi, di PHP 8.3 dan 8.4.
- Pembuatan database diuji di MySQL dan PostgreSQL sungguhan.
- Installer dicoba di PowerShell, CMD, Git Bash, dan Linux.
- Server MCP dicoba dengan minimal satu asisten coding sungguhan.
- Lapis B diuji dengan provider palsu di CI, dan sekali dengan provider asli (butuh API key Anda).

## Sudah diputuskan

- Semua dirilis sekaligus sebagai 1.4.0; tidak ada 1.3.1.
- Lapis B (`php exora vibe "..."`) dan semua fitur pelengkap ikut.
- Mode ketat jadi pilihan installer, bawaannya tidak.
- Vibe ada di dalam `exora/exora`, mati secara bawaan.

## Yang dibutuhkan dari Anda

- Repositori baru untuk `exora/installer` dan pendaftarannya di Packagist (tahap 3).
- API key untuk menguji tahap 16 sekali dengan provider asli.
- Akun S3 asli bila ingin diuji di luar MinIO (opsional).
