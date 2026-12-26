# Exora — Rencana 1.4.1 dan 1.5.0

Berasal dari uji `exora new` oleh pengguna (MySQL, preset auth, Windows, PHP 8.4), 2026-12-26.

## Temuan

| #   | Temuan                                                                                | Penyebab                                                                                                             | Letak                |
| --- | ------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- | -------------------- |
| 1   | Akun contoh ditolak ("hanya dibuat bila APP_ENV=local") padahal `.env` berisi `local` | Aplikasi boot sebelum `.env` ada, sehingga `config('app.env')` masih `production`. Jenisnya sama dengan bug `--vibe` | framework            |
| 2   | Belasan pesan `Deprecated` sebelum pertanyaan pertama                                 | `bin/exora` memuat autoload global Composer, sehingga berkas paket global lain ikut dimuat                           | installer            |
| 3   | Terlalu banyak pertanyaan database (host, port, nama, user, password)                 | Semua ditanya di awal                                                                                                | installer, framework |
| 4   | Muncul "Error: Database belum ada" lalu menu 6 pilihan                                | Database baru dianggap kegagalan                                                                                     | framework            |
| 5   | Migrate langsung jalan tanpa ditanya                                                  | Tidak ada pertanyaannya                                                                                              | installer, framework |
| 6   | Output Composer panjang menenggelamkan pertanyaan dan hasil                           | Diteruskan apa adanya                                                                                                | installer            |

## Hasil pemeriksaan menyeluruh (2026-12-26)

### Mendesak (1.4.1)

- [x] **`public/.htaccess` tidak ada.** Di Apache (Laragon, XAMPP, cPanel) semua route selain `/` menjawab 404. Terbukti: `exora-coba.test/login` 404. Perlu `.htaccess` di skeleton, panduan untuk proyek lama, dan pemeriksaan di `doctor`. Uji dengan Apache sungguhan, termasuk header `Authorization`.
- [x] Contoh konfigurasi nginx (`try_files`) dan panduan deploy: document root harus `public/`, supaya `.env` tidak bisa diunduh.
- [x] Akun contoh lewat `exora new`: terbukti nol user (lihat temuan 1).

### Penting sebelum dipakai di produksi

- [x] **Belum ada pengaturan trusted proxy.** Di belakang reverse proxy atau Cloudflare semua pengunjung beralamat sama, sehingga batas percobaan login, daftar, dan lupa password dipakai bersama. `X-Forwarded-Proto` juga dipercaya dari siapa saja.
- [x] `redirect()->back()` memakai `Referer` apa adanya (bisa mengarah ke situs luar) dan membaca `$_SERVER`, bukan request.
- [x] Log harian di `storage/logs` tidak pernah dihapus: beri batas jumlah hari.

### Jaring pengaman

- [x] CI framework hanya Ubuntu. Tambahkan Windows.
- [x] Uji lewat Apache di CI, bukan hanya `php exora serve`.
- [x] Uji `install` mode interaktif sampai pertanyaan terakhir.

### Sudah diperiksa dan baik

- `composer audit` dan `npm audit`: nol temuan.
- Login, verifikasi dua langkah, reset password, "ingat saya", dan ganti email.
- Tautan di email memakai `APP_URL`, bukan header `Host`.
- Antrean sudah punya `queue:failed`, `queue:retry`, dan `queue:flush`.

## 1.4.1 dan installer 1.0.1: perbaikan

- [x] Akun contoh: setelah `.env` dibuat, `app.env` di konfigurasi ikut diperbarui (sekali, untuk vibe dan seeder). Test: `install` pada proyek tanpa `.env`, jawab `y`, akun ada.
- [x] `bin/exora` tidak lagi memuat autoload global; installer tidak punya dependensi.
- [x] Database: setelah jenis dipilih tidak ada pertanyaan lain. Bawaan `127.0.0.1`, port standar, user `root` (MySQL) atau `postgres`, password kosong, nama dari nama folder (`exora` bila nama folder tidak bisa dipakai).
- [x] Database belum ada: langsung dibuat, satu baris keterangan, tanpa pesan error.
- [x] Koneksi gagal (password salah, server mati): baru menu pemulihan yang sekarang.
- [x] Database sudah ada dan berisi tabel: beri tahu, dan bawaan migrate menjadi "tidak".
- [x] Tanya "Jalankan migrate sekarang?" (bawaan ya). Bila tidak: akun contoh tidak ditanya, dan pesan akhir menyebut `php exora migrate`.
- [x] Opsi untuk yang butuh: `--db-host`, `--db-port`, `--db-name`, `--db-user`, `--migrate`, `--no-migrate`. Password tidak lewat opsi (tersimpan di riwayat terminal).

### Provider AI pihak ketiga

Temuan: key penyedia pihak ketiga yang kompatibel dengan Anthropic dikirim ke `api.anthropic.com` dan ditolak (`invalid x-api-key`). `AiManager` sudah membaca `base_url`, tetapi `config/ai.php` di skeleton tidak menyediakannya.

- [x] `ANTHROPIC_BASE_URL` di `config/ai.php`, `.env.example`, dan panduan AI. Kosong = Anthropic asli. Diisi tanpa `/v1`.
- [x] Pemberitahuan sebelum data dikirim menyebut **alamat tujuan**, bukan hanya nama provider.
- [x] Pesan `401` menyebut alamat yang dipakai dan variabel yang perlu dicek.
- [x] Penyedia yang meminta `Authorization: Bearer` alih-alih `x-api-key`: sediakan pilihan.
- [ ] Uji `php exora vibe` (termasuk pemakaian alat dan thinking) dengan minimal satu penyedia pihak ketiga; yang tidak didukung ditulis di panduan.

- [x] Blok AI di `.env.example` dikelompokkan per provider, diberi jarak dan komentar, supaya tidak salah isi:

```ini
# ===== AI (optional) =====
# Which block below is used: anthropic or openai
AI_PROVIDER=anthropic

# --- Anthropic, or a service compatible with it ---
ANTHROPIC_API_KEY=
ANTHROPIC_MODEL=
# Empty = official Anthropic. Third party: their address, without /v1
ANTHROPIC_BASE_URL=

# --- OpenAI, or a service compatible with it ---
OPENAI_API_KEY=
OPENAI_MODEL=
# Empty = official OpenAI. Third party: their address, with /v1
OPENAI_BASE_URL=
```

- [x] `config/ai.php`: nilai kosong di kedua `*_BASE_URL` berarti alamat resmi (`?:`, bukan bawaan `env()`).

## 1.5.0 dan installer 1.1.0: tampilan

Sasaran: terasa serapi `laravel new`.

- [ ] Logo teks "EXORA" dan versi di awal.
- [ ] Pertanyaan berwarna dengan jarak yang jelas; bawaan terlihat.
- [ ] Langkah ditampilkan satu baris per langkah (unduh, pasang, database, migrate) dengan tanda selesai. Output Composer hanya muncul bila gagal atau dengan `-v`.
- [ ] Ringkasan akhir: folder, database, akun contoh, perintah berikutnya, alamat lokal.
- [ ] Tanpa warna bila bukan terminal atau `NO_COLOR` diisi.
- [ ] Pilih dengan tombol panah: **uji kelayakan dulu**. Linux, macOS, dan WSL memakai `stty`. Windows asli tidak bisa membaca tombol dari PHP biasa (FFI mati di bawaan Laragon); calon jalannya skrip PowerShell kecil. Daftar bernomor tetap jadi cadangan.
- [ ] Installer tetap tanpa dependensi.

## Selesai jika (1.4.1 dan tampilan)

- `exora new` dengan MySQL bawaan hanya menanyakan: bahasa, jenis proyek, database, mode ketat, Git, asisten AI, migrate, akun contoh.
- Dijalankan dalam **mode interaktif** (bukan hanya `-n`) di CMD, PowerShell, Git Bash, dan Linux.
- Tidak ada pesan `Deprecated` pada komputer yang punya paket global lain.

## Proyek publik (tidak menunggu nomor versi)

- [ ] `SECURITY.md`: cara melaporkan celah secara tertutup, dan versi yang didukung.
- [ ] `CONTRIBUTING.md`: cara menyiapkan, menjalankan test, PHPStan, dan cs; kode berbahasa Inggris.
- [ ] Dokumentasi online dari 19 halaman panduan yang sudah ada (mis. GitHub Pages), satu sumber, tidak disalin manual.
- [ ] `composer.json` untuk paket `excel`, `pdf`, `notification`, dan `redis`.

## 1.5.0: tampilan aplikasi yang nyaman di mata

Masukan pengguna (2026-12-26): tampilan hitam-putih disukai, tetapi melelahkan mata bila dipakai lama. Gaya monokrom **dipertahankan**, kontrasnya yang dilunakkan.

| | Latar | Teks | Teks pendukung |
| --- | --- | --- | --- |
| Terang, sekarang | `#ffffff` | `#0a0a0a` | `#5c5c5c` |
| Terang, usulan | `#f3f3f4` (kartu `#fbfbfc`) | `#262628` | `#5a5a5e` |
| Gelap, sekarang | `#0a0a0a` | `#f4f4f4` | `#a3a3a3` |
| Gelap, usulan | `#18181b` (kartu `#212125`) | `#d4d4d8` | `#9d9da3` |

- [x] Warna usulan di `skeleton/public/css/app.css`, terang dan gelap.
- [x] Bidang terbalik (`.invert`, hitam pekat di samping putih) dilunakkan di halaman yang dipakai lama: dasbor, profil, pengaturan.
- [x] Garis latar (grid) dihilangkan dari dasbor.
- [ ] Jarak antar baris dan ukuran teks di dasbor diperiksa.
- [x] Warna status (berhasil, peringatan, gagal) yang lembut, agar tidak semua bergantung pada hitam-putih.
- [x] Kontras teks tetap minimal 4.5:1.
- [ ] Pengguna mencoba contohnya lebih dulu sebelum diterapkan ke semua halaman.

## 1.5.0: kandidat fitur

Belum dijanjikan. Dipilih setelah Exora dipakai untuk satu aplikasi sungguhan.

| Fitur                          | Isi                                                                                       | Besar  |
| ------------------------------ | ----------------------------------------------------------------------------------------- | ------ |
| Panel admin otomatis           | Lanjutan `make:crud`: daftar, cari, ubah, hapus dari model, hak akses lewat policy        | sedang |
| Login Google/GitHub (OAuth)    | Tombol masuk, tautkan ke akun yang ada, tanpa mengambil alih akun hanya karena email sama | sedang |
| Realtime (WebSocket/broadcast) | Butuh proses server terpisah; perlu rancangan sendiri                                     | besar  |

Saran urutan: panel admin, OAuth, baru realtime.
