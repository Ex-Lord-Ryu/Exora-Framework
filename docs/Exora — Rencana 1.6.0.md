# Exora — Rencana 1.6.0: tampilan bawaan yang ringkas

Status: contoh disetujui pengguna (2026-12-28); tahap 2 sampai 5 sudah diterapkan di `release/1.6.0`.

## Tujuan

Minimalis tetapi berkesan: isi dan fungsi di depan, ukuran secukupnya, nyaman di PC dan HP.

## Temuan (dilihat 2026-12-28, proyek 1.5.0, PC 1366×768 dan HP 390 px, tema gelap)

| # | Masalah | Dampak |
|---|---|---|
| 1 | Di HP, tabel terpotong: kolom Peran dan Aksi (Pengguna) serta tautan Ubah (make:admin) tidak terlihat tanpa digeser | Fungsi utama tersembunyi |
| 2 | Di HP, tiga kartu dasbor ditumpuk penuh dan menghabiskan satu layar | Aktivitas baru terlihat setelah digulir |
| 3 | Bilah atas berisi empat tombol bulat; ikon tema warna dan terang/gelap mirip | Ramai, sulit ditebak |
| 4 | Di PC, halaman Profil dan Keamanan hanya satu kolom sempit; separuh kanan kosong | Banyak menggulir padahal layar lega |
| 5 | Judul, tombol, jarak kartu, dan pemberitahuan berukuran besar | Sedikit isi per layar |
| 6 | Menu samping hanya teks; di HP semua menu ada di balik tombol ☰ | Pindah halaman butuh dua ketukan |

## Aturan desain

1. **Fungsi di depan.** Di setiap halaman, tindakan utama terlihat tanpa menggulir.
2. **Satu ciri khas.** Tanda setengah lingkaran dari logo dipakai sebagai penanda: kelengkapan profil, halaman kosong, dan sedang memuat. Selain itu tampilan dibuat tenang.
3. **Garis dan jarak, bukan kotak di dalam kotak.** Kartu hanya untuk kelompok yang memang terpisah.
4. **Tetap tanpa dependensi.** CSS dan JS biasa, tanpa proses build. Enam tema dan mode terang/gelap dipertahankan.

## Ukuran

| Bagian | Sekarang | Usulan PC | Usulan HP |
|---|---|---|---|
| Judul halaman | 28 px | 22 px | 20 px |
| Tinggi tombol | 46 px | 38 px | 44 px |
| Tinggi isian | 44 px | 38 px | 44 px |
| Jarak dalam kartu | 28 px | 20 px | 16 px |
| Sudut | 10 / 16 px | 8 / 12 px | 8 / 12 px |

Di HP, semua yang bisa diketuk minimal 44 px. Teks isian tetap 16 px agar iPhone tidak memperbesar layar sendiri.

## Tahapan

### Tahap 1: contoh tampilan (disetujui dulu sebelum diterapkan)

- [x] Satu berkas contoh berisi dasbor, daftar Pengguna, dan Keamanan, versi PC dan HP, terang dan gelap.
- [x] Pengguna mencoba dan memberi catatan.

### Tahap 2: dasar

- [x] Skala ukuran dan jarak sebagai variabel CSS; tombol, isian, kartu, tabel, pemberitahuan mengikutinya.
- [x] Kumpulan kecil ikon SVG di dalam proyek (menu, terang/gelap, tema, tambah, cari).

### Tahap 3: kerangka halaman

- [x] PC: menu samping berikon, bisa diciutkan.
- [x] HP: navigasi bawah untuk halaman utama; menu admin di "Lainnya".
- [x] Bilah atas: bahasa, tema, dan terang/gelap dipindahkan ke menu akun. Halaman tamu memakai satu tombol pengaturan.

### Tahap 4: isi halaman

- [x] Tabel menjadi daftar baris di HP, sehingga semua kolom dan aksi terlihat.
- [x] Dasbor: ringkasan dalam satu baris padat, lalu aktivitas.
- [x] Profil dan Keamanan: di PC judul bagian di kiri dan isiannya di kanan; di HP tetap satu kolom.
- [x] Pemberitahuan menjadi pesan kecil yang hilang sendiri, dan tetap terbaca tanpa JavaScript.
- [x] Masuk, daftar, dan lupa password: lebih ringkas, tombol Google/GitHub berdampingan dan berikon.
- [x] Halaman depan, halaman galat, dan halaman kosong mengikuti gaya yang sama.

### Tahap 5: `make:crud` dan `make:admin`

- [x] Halaman yang dibuatkan memakai pola yang sama (daftar di HP, tombol Tambah mudah dijangkau).
- [x] Judul dan kolom bawaan bisa diberi teks sendiri lewat `lang/`.

### Tahap 6: pemeriksaan

- [x] Halaman diperiksa otomatis di 360, 390, 768, 1366, dan 1920 px: tanpa gulir menyamping.
- [x] Fokus keyboard terlihat. Kontras teks minimal 4.5:1 di enam tema, terang dan gelap.
- [ ] Urutan fokus dicoba langsung dengan keyboard.
- [x] Test, PHPStan, dan cs lulus; proyek baru `auth`, `web`, dan `api` jalan.
- [ ] Pengguna mencoba di HP sungguhan. (2026-12-28: dicoba dengan tampilan HP di browser, puas.)

## Ditunda (ide setelah contoh diterapkan, 2026-12-28)

- Dasbor admin menampilkan jumlah pengguna dan pendaftar terbaru.
- Tambah pengguna dari panel admin.
- Pencarian langsung saat mengetik; tombol Cari tetap ada tanpa JavaScript.

## Proyek lama

Tampilan ada di berkas proyek, jadi `composer update` tidak mengubah proyek lama. Panduan upgrade akan memuat daftar berkas yang perlu disalin.

## Di luar rencana ini

Grafik di dasbor, notifikasi langsung (realtime), dan pembuat tema.
