# Exora — Rencana Pengembangan

23 Desember 2026

## Kondisi saat ini

Exora 1.0.0 punya fondasi yang lengkap, tetapi belum layak dipakai di server publik. Proyek baru gagal jalan, dan pembatas login tidak bekerja. Keduanya harus beres di rilis 1.0.1.

Dasar pemeriksaan: source `Exora-Framework` dan `Exora-Skeleton` per 23 Desember 2026, dijalankan di PHP 8.3 dengan SQLite. `composer install` tidak bisa dijalankan karena Packagist tidak bisa diakses. 234 test PHP lulus dengan PHPUnit 9.6 (bukan versi 11 milik proyek), dan 21 test JavaScript lulus. Test yang ada belum menangkap masalah di bawah. PHPStan, cek format, dan MySQL belum diuji.

## Daftar masalah

Bukti **Diuji** berarti masalahnya muncul saat dijalankan. **Kode** berarti ditemukan dengan membaca source.

### Keamanan

| No | Masalah | Dampak | Perbaikan | Bukti |
| --- | --- | --- | --- | --- |
| K1 | `RateLimiter` dibuat tanpa penyimpanan, hitungan hilang tiap request | Login bisa ditebak tanpa batas | Simpan hitungan di cache, per IP dan akun | Diuji |
| K2 | Sesi di server tidak pernah kedaluwarsa; `gc()` tidak dipanggil | ID sesi lama tetap berlaku, file menumpuk | Cek umur saat dibaca, jalankan gc berkala | Kode |
| K3 | Token CSRF juga diterima dari cookie, yang dikirim otomatis oleh browser | Perlindungan CSRF bisa lemah | Terima hanya dari header atau `_token` | Kode |
| K4 | `SESSION_SECURE` default `false` dan tidak ada di `.env.example` | Cookie sesi bisa terkirim lewat HTTP | Aktif otomatis saat HTTPS atau produksi | Kode |

### Fungsi

| No | Masalah | Dampak | Perbaikan | Bukti |
| --- | --- | --- | --- | --- |
| F1 | Folder `storage/` tidak ada di skeleton | Semua `php exora` crash di proyek baru | Tambah folder dan `.gitkeep` | Diuji |
| F2 | Antrian membuat tabel saat boot | Database mati, semua perintah ikut mati | Pindahkan ke migration | Diuji |
| F3 | CSRF berlaku juga untuk `/api/*` | Semua POST API ditolak dengan 419 | Pisahkan middleware web dan API | Diuji |
| F4 | Error handler dibuat tanpa logger | Error 500 tidak tercatat | Pakai `Handler::fromApplication()` | Diuji |
| F5 | Job yang worker-nya mati tetap berstatus dipesan | Job tidak pernah diproses lagi | Tambah `retry_after` | Kode |
| F6 | “Remember me” hanya disimpan di sesi | Login tetap hilang saat sesi habis | Cookie khusus dengan token di database | Kode |

### Instalasi dan kenyamanan

| No | Masalah | Dampak | Perbaikan | Bukti |
| --- | --- | --- | --- | --- |
| I1 | `skeleton/` di-`export-ignore` | `php exora new` kemungkinan gagal dari Packagist | Pakai `composer create-project` | Kode |
| I2 | `new` menulis repository `path` ke `composer.json` | Proyek terikat ke folder lokal | Hapus untuk rilis publik | Kode |
| I3 | Lisensi skeleton tertulis `MITx` | Lisensi tidak valid | Ganti ke `MIT` | Kode |
| I4 | README masih menulis “Privat” | Bertentangan dengan `LICENSE` | Perbarui README | Kode |
| I5 | `.env.example` kurang; `AI_MODEL` dipakai dua provider | Ganti provider membuat request gagal | Lengkapi, pisahkan model per provider | Kode |
| I6 | Tidak ada migration `users` | Fitur login tidak bisa langsung dipakai | Sediakan lewat `make:auth` | Kode |
| I7 | Error koneksi database berupa stack trace mentah | Pemula sulit tahu penyebabnya | Pesan singkat dan saran perbaikan | Diuji |

### AI, upload, dan dependensi

| No | Masalah | Dampak | Perbaikan | Bukti |
| --- | --- | --- | --- | --- |
| A1 | Tool yang butuh konfirmasi tetap jalan jika `confirmToolsWith()` tidak dipasang | AI bisa mengubah atau menghapus data tanpa persetujuan | Tolak secara default | Diuji |
| A2 | Contoh `ai-chat` memberi riwayat percakapan ke siapa pun yang tahu ID-nya | Orang lain bisa membaca chat, dan pola ini mudah ditiru | Simpan pemilik percakapan, cek hak akses | Kode |
| A3 | Pesan error dari tool dikirim utuh ke provider AI | Detail internal bisa bocor | Kirim pesan umum, catat detail di log | Kode |
| A4 | Aturan `image` dan `mimes` hanya mengecek ekstensi nama file; `svg` dianggap gambar | File berbahaya bisa lolos upload | Cek isi file dengan `finfo`, keluarkan `svg` | Diuji (`image`), Kode (`mimes`) |
| A5 | `npm audit` melaporkan 7 celah pada alat pengembangan, 4 kritis | Berisiko di komputer developer dan CI | Naikkan Vitest ke versi yang sudah diperbaiki | Diuji |

Belum ada sama sekali: PostgreSQL, mail, file storage, PDF, Excel, dan mode vibe coding.

## Rencana rilis

Urutannya: perbaiki yang rusak, buat nyaman, baru tambah fitur. Nomor di dalam kurung merujuk ke daftar masalah.

### 1.0.1: bisa jalan dan aman

- [ ] Folder `storage/` di skeleton (F1)
- [ ] Tabel antrian lewat migration (F2)
- [ ] Middleware web dan API terpisah (F3)
- [ ] Logging error (F4)
- [ ] Rate limiter yang tersimpan (K1)
- [ ] Kedaluwarsa sesi, CSRF, cookie aman (K2, K3, K4)
- [ ] Instalasi, lisensi, dan README (I1 sampai I4)
- [ ] Test CI yang membuat proyek baru dari nol lalu memanggil `/` dan sebuah POST API

* [ ] Konfirmasi tool AI wajib secara default (A1)
* [ ] Pemeriksaan isi file upload (A4)
* [ ] Contoh `ai-chat` dengan cek hak akses, dan error tool yang aman (A2, A3)

### 1.1.0: nyaman dipakai

- [ ] `.env.example` lengkap (I5)
- [ ] `php exora doctor`: cek PHP, ekstensi, folder, `.env`, database
- [ ] Pesan error yang ramah (I7)
- [ ] `php exora make:auth` beserta migration `users` (I6, F6)
- [ ] `retry_after` pada antrian (F5)
- [ ] `php exora make:crud`

* [ ] Perbarui Vitest dan dependensi pengembangan (A5)

### 1.2.0: fitur aplikasi nyata

- [ ] File storage dan upload
- [ ] Mail
- [ ] Export CSV bawaan
- [ ] Paket opsional `exora/pdf` (Dompdf)
- [ ] Paket opsional `exora/excel` (OpenSpout)
- [ ] Driver PostgreSQL

### 1.3.0: vibe coding

- [ ] `vibe:enable`, `vibe:disable`, `vibe:status`
- [ ] MCP server lokal yang hanya berjalan di `APP_ENV=local`
- [ ] Checkpoint dan `vibe:undo`
- [ ] Generator dari prompt dengan persetujuan diff

Oracle menyusul setelah 1.3.0.

## Aturan selesai

Satu item dianggap selesai jika:

- ada test yang gagal sebelum diperbaiki dan lulus sesudahnya;
- PHPUnit, PHPStan, dan cek format lulus di CI;
- dicoba di proyek baru hasil skeleton, bukan hanya di dalam repo framework;
- `CHANGELOG.md` dan dokumentasi diperbarui.

## Yang perlu diputuskan

- **Versi PHP minimal.** PHP 8.2 tidak mendapat patch keamanan lagi setelah 31 Desember 2026. Saran: naik ke 8.3 di 1.1.0.
- **Cara membuat proyek baru.** Saran: `composer create-project` dari `Exora-Skeleton`, sehingga skeleton cukup dirawat di satu tempat.
- **Kompatibilitas.** Perbaikan F2 dan F3 mengubah perilaku. Selama belum ada pengguna lain, masih aman masuk 1.0.1.
