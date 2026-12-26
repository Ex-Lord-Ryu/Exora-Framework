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

- [x] Logo teks "EXORA" dan versi di awal.
- [x] Pertanyaan berwarna dengan jarak yang jelas; bawaan terlihat.
- [x] Langkah ditampilkan satu baris per langkah (unduh, pasang, database, migrate) dengan tanda selesai. Output Composer hanya muncul bila gagal atau dengan `-v`.
- [x] Ringkasan akhir: folder, database, akun contoh, perintah berikutnya, alamat lokal.
- [x] Tanpa warna bila bukan terminal atau `NO_COLOR` diisi.
- [x] Pilih dengan tombol panah: **uji kelayakan dulu**. Linux, macOS, dan WSL memakai `stty`. Windows asli tidak bisa membaca tombol dari PHP biasa (FFI mati di bawaan Laragon); calon jalannya skrip PowerShell kecil. Daftar bernomor tetap jadi cadangan. **Linux sudah jadi dan diuji (2026-12-26); Windows diuji pengguna dengan skrip uji dan sudah dipasang.**
- [x] Installer tetap tanpa dependensi.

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

## 1.5.0: tema bawaan

Disetujui pengguna (2026-12-26) setelah mencoba contohnya: enam tema, masing-masing terang dan gelap, dengan **Hitam putih sebagai bawaan**. Sudah dipasang (tahap 1).

| Tema | Mode | `bg` | `surface` | `ink` | `muted` | `line` | `soft` | `field` | `accent` | `on-accent` | `success` |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Hitam putih (`mono`) | terang | `#f3f3f4` | `#fbfbfc` | `#262628` | `#5a5a5e` | `#dededf` | `#e9e9eb` | `#77777d` | `#262628` | `#f3f3f4` | `#2f6f4f` |
| Hitam putih (`mono`) | gelap | `#18181b` | `#202024` | `#d6d6da` | `#9e9ea5` | `#303035` | `#28282d` | `#75757d` | `#d6d6da` | `#18181b` | `#8cc9a8` |
| Laut (`ocean`) | terang | `#eef1f5` | `#f8fafc` | `#222c3a` | `#526072` | `#d6dde6` | `#e3e8ef` | `#6d7c90` | `#2d5a8a` | `#f5f9fd` | `#2a6f5c` |
| Laut (`ocean`) | gelap | `#141a22` | `#1b222c` | `#d2dae5` | `#96a3b4` | `#2b3441` | `#232c38` | `#6d7b8e` | `#8db8e2` | `#10202f` | `#86cbb4` |
| Hutan (`forest`) | terang | `#eef1ec` | `#f8faf6` | `#253027` | `#535f54` | `#d7ded4` | `#e4e9e1` | `#6c7a6d` | `#3c6647` | `#f4faf4` | `#2f6f43` |
| Hutan (`forest`) | gelap | `#151a16` | `#1c231e` | `#d3dbd2` | `#98a598` | `#2d362f` | `#252d27` | `#6e7c6f` | `#93c49d` | `#132117` | `#93c49d` |
| Toska (`teal`) | terang | `#edf2f2` | `#f8fbfb` | `#1f2e30` | `#4d5f61` | `#d4dfe0` | `#e2eaea` | `#68797b` | `#176569` | `#f0fafa` | `#2f6f43` |
| Toska (`teal`) | gelap | `#121a1b` | `#192324` | `#d0dcdc` | `#93a5a7` | `#283638` | `#212d2f` | `#6a7d80` | `#7cc4c6` | `#0c2223` | `#93c49d` |
| Madu (`amber`) | terang | `#f2f1ee` | `#fbfaf8` | `#2b2a26` | `#59574f` | `#dddbd4` | `#e8e7e1` | `#77746a` | `#7d5a00` | `#fffaeb` | `#2f6f4f` |
| Madu (`amber`) | gelap | `#191917` | `#22211e` | `#d9d7ce` | `#a09d92` | `#34332e` | `#2b2a26` | `#77746a` | `#e0b64f` | `#241a00` | `#8cc9a8` |
| Jingga (`orange`) | terang | `#f3f1f0` | `#fcfbfa` | `#2e2a28` | `#605854` | `#e0dbd8` | `#eae6e3` | `#7b716c` | `#a04a12` | `#fff6f0` | `#2f6f4f` |
| Jingga (`orange`) | gelap | `#1a1817` | `#23201e` | `#dcd6d3` | `#a59c97` | `#37322f` | `#2d2927` | `#7b716c` | `#eea26c` | `#2b1405` | `#8cc9a8` |

- [x] Palet di `app.css` lewat atribut `data-palette`; warna aksen untuk tombol utama, menu aktif, dan avatar.
- [x] Merah khusus tema Jingga (terang `#a81f45`, gelap `#f4829f`) supaya tombol hapus tidak mirip tombol utama.
- [x] Pemilih tema di bilah atas, di samping tombol terang/gelap, di semua tata letak (panel, publik, masuk).
- [x] Pilihan pengguna disimpan di browser dan diterapkan sebelum halaman tampil (tanpa kedip).
- [x] `config/app.php`: tema bawaan, dan pilihan untuk menyembunyikan pemilih.
- [x] Nama tema di kode berbahasa Inggris; nama tampil ikut locale.
- [x] Panduan menambah tema sendiri (satu blok warna).

## 1.5.0: kandidat fitur

Belum dijanjikan. Dipilih setelah Exora dipakai untuk satu aplikasi sungguhan.

| Fitur                          | Isi                                                                                       | Besar  |
| ------------------------------ | ----------------------------------------------------------------------------------------- | ------ |
| Panel admin otomatis           | Lanjutan `make:crud`: daftar, cari, ubah, hapus dari model, hak akses lewat policy        | sedang |
| Login Google/GitHub (OAuth)    | Tombol masuk, tautkan ke akun yang ada, tanpa mengambil alih akun hanya karena email sama | sedang |
| Realtime (WebSocket/broadcast) | Butuh proses server terpisah; perlu rancangan sendiri                                     | besar  |

Saran urutan: panel admin, OAuth, baru realtime.

## 1.5.0: panel admin (tahap 3)

Dua peran (`user` dan `admin`); berkas dibuatkan di proyek dan bisa diubah.

- [x] Kolom `role`, middleware `admin`, `php exora admin:add` dan `admin:remove`.
- [x] Halaman Pengguna: cari, jadikan atau cabut admin, hapus. Akun sendiri tidak bisa diubah, sehingga selalu ada admin.
- [x] `php exora make:admin`: cari, urutkan kolom, halaman, tambah, ubah, hapus, menu, dan test.
- [x] Perubahan data dari halaman admin tercatat di aktivitas.

## 1.5.0: masuk dengan Google dan GitHub (tahap 4)

- [x] Alur OAuth 2 dengan `state` sekali pakai dan PKCE di paket `auth`; tombol muncul hanya bila kredensial diisi.
- [x] Email yang sama saja tidak membuka akun yang sudah ada; 2FA tetap diminta.
- [x] Sambungkan (dengan password) dan putuskan dari halaman Keamanan; ganti password lewat email memutus sambungan.
- [x] Uji dengan akun Google sungguhan: pengguna, 2026-12-26, berjalan normal.
- [x] Uji dengan akun GitHub sungguhan: pengguna, 2026-12-26, berjalan normal.
