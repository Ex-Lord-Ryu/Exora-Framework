# Exora — Rencana 1.0.2 dan 1.2.0

23 Desember 2026

## 1.0.2: `.env` dan database

Rilis ini cukup di `Exora-Skeleton`; framework tidak perlu berubah. Ukurannya kecil sampai menengah.

### Isi `.env.example`

```env
APP_NAME=Exora
APP_ENV=local
APP_DEBUG=true
APP_KEY=
APP_LOCALE=id

# ===== Database =====
# sqlite = storage/database.sqlite; untuk MySQL/MariaDB isi mysql lalu buka komentar di bawah
DB_CONNECTION=sqlite
# DB_HOST=127.0.0.1
# DB_PORT=3306
# DB_DATABASE=exora
# DB_USERNAME=root
# DB_PASSWORD=
# DB_CHARSET=utf8mb4
# DB_SOCKET=

# ===== Sesi, cache, antrian =====
SESSION_LIFETIME=120
SESSION_SECURE=
CACHE_DRIVER=file
QUEUE_CONNECTION=database

# ===== Log =====
LOG_CHANNEL=file
LOG_LEVEL=debug

# ===== AI (opsional) =====
AI_PROVIDER=anthropic
ANTHROPIC_API_KEY=
ANTHROPIC_MODEL=
OPENAI_API_KEY=
OPENAI_MODEL=
OPENAI_BASE_URL=https://api.openai.com/v1
```

### Perubahan pendukung

- [x] `config/database.php`: baca `DB_CHARSET` dan `DB_SOCKET` (menjadi `unix_socket`).
- [x] `config/database.php`: untuk SQLite pakai `env('DB_DATABASE') ?: <path bawaan>`. Sekarang `DB_DATABASE=` yang kosong tidak kembali ke path bawaan.
- [x] `config/session.php`: baca `SESSION_LIFETIME`.
- [x] Buat `config/logging.php` berisi `default` dan `level`.
- [x] `config/ai.php`: pakai `ANTHROPIC_MODEL` dan `OPENAI_MODEL`, dengan `AI_MODEL` sebagai cadangan.
- [x] `docs/02-database/`: cara pindah dari SQLite ke MySQL, langkah demi langkah.
- [x] `CHANGELOG.md`: tulis 1.0.2. Nomornya sekarang 0.2.0, padahal tag sudah v1.0.1.

Jangan tambahkan `DB_PREFIX` dulu: framework punya fungsinya, tetapi query belum memakainya.

### Selesai jika

- Proyek baru jalan dengan SQLite tanpa mengubah `.env`.
- Pindah ke MySQL cukup mengubah `.env`, lalu `php exora migrate` berhasil.
- Tag `v1.0.2` dibuat setelah CI lulus.

### Wajib sebelum lanjut ke 1.2.0

**Pekerjaan 1.2.0 tidak boleh dimulai sebelum 1.0.2 di-commit dan dirilis.** Semua langkah ini harus tercentang, tanpa kecuali.

- [x] Semua perubahan 1.0.2 sudah di-commit.
- [x] Commit sudah di-push ke `main` `Exora-Skeleton`.
- [x] CI atau pengecekan proyek baru lulus.
- [x] Tag `v1.0.2` dibuat dan di-push.
- [x] GitHub Release `v1.0.2` diterbitkan dengan isi dari `CHANGELOG.md`.
- [x] `composer create-project` sudah mengambil versi 1.0.2.
- [x] Branch untuk 1.2.0 dibuat dari tag `v1.0.2`.

## Kekurangan yang masih ada di 1.0.1

1.0.1 sudah memperbaiki crash `storage/`, CSRF di API, logging, rate limiter, sesi, dan konfirmasi tool AI. Temuan di bawah berasal dari membaca source 1.0.1; test tidak dijalankan ulang.

| Kekurangan | Dampak | Target |
| --- | --- | --- |
| “Remember me” hanya disimpan di sesi | Login tetap hilang saat sesi habis | 1.2.0 |
| Job yang worker-nya mati tetap berstatus dipesan | Job tidak pernah diproses lagi | 1.2.0 |
| Belum ada middleware `guest` | User yang sudah login masih bisa membuka halaman login | 1.2.0 |
| Belum ada `@error` atau `$errors` di view | Pesan error form harus diambil manual | 1.2.0 |
| Belum ada aturan `current_password` | Ganti password harus dicek manual | 1.2.0 |
| Belum ada mail | “Lupa password” tidak bisa dibuat | 1.2.0 |
| Belum ada file storage | Upload foto profil harus diurus manual | 1.2.0 |
| Skeleton tidak punya migration `users` | Auth tidak bisa langsung dipakai | 1.2.0 |
| Daftar command dan provider ditulis di `bootstrap/app.php` proyek | Command baru tidak muncul di proyek lama tanpa diedit | 1.2.0 |
| Belum ada `Route::get()`, hanya `$router->get()` | Belum terasa seperti Laravel | 1.2.0 |
| Belum ada `doctor` dan pesan error database yang ramah | Pemula sulit mencari penyebab | 1.2.0 |
| `route:cache` belum ada | Belum sesuai spesifikasi visi | 1.3.0 |
| PostgreSQL, PDF, dan Excel belum ada | Fitur belum lengkap | 1.2.0 |

Mode vibe coding menyusul di 1.3.0.

## 1.2.0: skeleton dengan tampilan siap pakai

Proyek baru langsung punya halaman depan, login, register, dashboard, dan profil. Semuanya template `.exo.php` dengan satu file CSS dan sedikit JavaScript, tanpa wajib Node.js.

### Pilihan saat membuat proyek

`composer create-project` menjalankan `php exora install`, lalu user memilih sendiri jenis proyek dan database.

| Jenis proyek | Isi |
| --- | --- |
| Pakai auth | Semua halaman di bawah: login, register, dashboard, profil |
| Tanpa auth | Tampilan dan layout siap pakai, tanpa login dan tabel `users` |
| Polos | Hanya struktur dasar, satu route web, dan `/api/health` |

| Database | Yang disiapkan installer |
| --- | --- |
| SQLite (bawaan) | File di `storage/`, langsung jalan |
| MySQL / MariaDB | Tanya host, port, nama database, user, password; tulis ke `.env` |
| PostgreSQL | Sama seperti MySQL, port bawaan 5432 |

- [ ] Pilihan juga bisa lewat opsi: `--preset=auth|web|api` dan `--db=sqlite|mysql|pgsql`.
- [ ] Tanpa terminal interaktif (CI), pakai bawaan: auth dan SQLite.
- [ ] Installer mengecek ekstensi PDO dan koneksi sebelum migrate.
- [ ] CI mencoba ketiga jenis proyek dan ketiga database.

### Halaman

| Halaman | Isi |
| --- | --- |
| Beranda | Nama aplikasi, tombol Masuk dan Daftar |
| Login | Email, password, lihat password, remember me, tautan lupa password |
| Register | Nama, email, password dan konfirmasinya |
| Lupa dan reset password | Token sekali pakai dengan batas waktu |
| Dashboard | Sapaan, kartu ringkasan, aktivitas terakhir, keadaan kosong yang jelas |
| Profil | Ubah nama, email, foto |
| Keamanan akun | Ganti password, keluar dari perangkat lain, hapus akun |
| Error | 403, 404, 419, 429, 500 dengan tampilan yang sama |

### Standar tampilan

- Layout dashboard: sidebar, topbar, dan menu user. Sidebar bisa ditutup di HP.
- Komponen dipakai ulang: tombol, input, kartu, tabel, alert, modal.
- Mode terang dan gelap.
- Teks bahasa Indonesia; `APP_LOCALE=en` untuk Inggris.
- Nyaman di lebar 360 px sampai desktop, bisa dipakai dengan keyboard, label form jelas.
- Tanpa CDN, supaya jalan offline.

### Keamanan yang wajib

- [ ] Rate limit pada login, register, dan lupa password.
- [ ] Pesan lupa password sama, baik email terdaftar maupun tidak.
- [ ] Ganti email dan hapus akun meminta password.
- [ ] Ganti password mengakhiri sesi lain.
- [ ] Token remember me dan reset disimpan dalam bentuk hash.
- [ ] Foto profil: cek isi file, batasi ukuran, ganti nama, simpan di luar `public/`.
- [ ] Test untuk setiap alur: berhasil, gagal, dan akses tanpa login.

## Urutan kerja 1.2.0

Kerjakan berurutan; tiap tahap satu pull request dan baru lanjut setelah test lulus.

**Syarat mulai:** seluruh daftar “Wajib sebelum lanjut ke 1.2.0” sudah tercentang.

1. **Naik ke PHP 8.3:** `composer.json` framework dan skeleton, matrix CI, dan dokumentasi.
2. **Bekal di framework:** `guest`, `@error` dan `$errors`, `current_password`, remember me yang tersimpan, `retry_after`.
3. **Rapikan boilerplate:** pendaftaran command dan provider pindah ke framework; tambah `Route::get()` tanpa menghapus `$router->get()`.
4. **PostgreSQL:** driver, grammar query dan schema, test di CI, contoh di `.env.example`.
5. **File storage dan mail:** disk lokal; driver mail `log` dan `smtp`, dalam paket terpisah.
6. **Tampilan dasar:** CSS, layout, komponen, halaman error.
7. **Auth:** migration `users`, login, register, lupa dan reset password.
8. **Dashboard dan profil.**
9. **PDF dan Excel:** paket opsional `exora/pdf` (Dompdf) dan `exora/excel` (OpenSpout), dengan contoh export di dokumentasi.
10. **Installer dan kemudahan:** `php exora install`, `php exora doctor`, `php exora storage:link` (hanya untuk file publik), seeder akun contoh khusus `APP_ENV=local`, pesan error database yang jelas.
11. **Rilis:** perbarui Vitest, dokumentasi, `CHANGELOG.md`, panduan upgrade dari 1.0.x, lalu coba `composer create-project` dari nol.

### 1.2.0 selesai jika

Dari `composer create-project`, Anda bisa migrate, daftar, login, ubah profil, dan ganti password dalam waktu di bawah 5 menit, tanpa menulis kode.

## Kesesuaian dengan visi

Acuan: [Exora Framework — Kerangka Awal](https://claude.ai/artifact/24sdLN3X85uaxTdAjoGQeZ).

| Prinsip | Cara 1.2.0 menjaganya |
| --- | --- |
| Ringan | Tampilan tinggal di skeleton, bukan di inti; tanpa dependensi UI |
| Modular | Mail dan storage jadi paket terpisah |
| Eksplisit | Controller dan view auth berupa file biasa di `app/`, bisa diubah atau dihapus |
| Familiar | `Route::get()`, `@error`, dan `guest` seperti di Laravel |
| Dipakai sendiri | Coba 1.2.0 di satu aplikasi nyata sebelum lanjut |

Visi menulis bahwa versi 1 belum membuat admin panel. Dashboard di sini hanya titik awal aplikasi: tidak ada manajemen user, role, atau CRUD otomatis.

## Keputusan

- **Jadwal rilis:** PostgreSQL, PDF, dan Excel masuk 1.2.0; vibe coding di 1.3.0.
- **PHP minimal:** 8.3 mulai 1.2.0.
- **Proyek baru:** user memilih pakai auth, tanpa auth, atau polos, sekaligus databasenya.
