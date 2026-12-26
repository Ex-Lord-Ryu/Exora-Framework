# Exora — Uji Coba Manual 1.4.0

Uji yang harus dilakukan manusia. Semuanya di proyek coba `C:\laragon\www\exora-coba`, lewat PowerShell.

Urutan yang disarankan: A (gratis), B (gratis bila sudah berlangganan Claude Code), C (berbayar, atau gratis lewat model lokal). Disk S3 tidak perlu kamu uji.

## Persiapan (sekali)

```powershell
cd C:\laragon\www\exora-coba
php exora doctor        # harus: Semua baik
php exora db:seed       # catat email dan password akun contoh yang tampil
php exora serve         # buka http://127.0.0.1:8000, biarkan jalan
```

Password akun contoh hanya tampil sekali. Bila terlewat, daftar akun baru di `/register`.

## A. Verifikasi dua langkah (±10 menit, gratis)

Butuh: aplikasi authenticator di HP (Google Authenticator, Microsoft Authenticator, atau Aegis).

1. Di `.env`, ubah menjadi `AUTH_TWO_FACTOR=true`, simpan, lalu jalankan ulang `php exora serve`.
2. Login, buka `http://127.0.0.1:8000/account/security`.
3. Di bagian "Verifikasi dua langkah", isi password, lanjutkan.
4. Pindai QR dengan HP, masukkan 6 angka. Simpan kode cadangan yang muncul.

| Coba | Harusnya | Hasil |
| --- | --- | --- |
| Pindai QR | Terbaca, nama akun muncul di aplikasi | ☐ |
| Masukkan 6 angka | "Verifikasi dua langkah aktif" | ☐ |
| Logout lalu login | Diminta kode | ☐ |
| Kode salah | Ditolak | ☐ |
| Kode benar | Masuk dasbor | ☐ |
| Login dengan satu kode cadangan | Berhasil | ☐ |
| Kode cadangan yang sama dipakai lagi | Ditolak | ☐ |
| Matikan verifikasi dua langkah, login lagi | Tidak diminta kode | ☐ |

### Sekalian: verifikasi email (gratis)

1. `.env`: `AUTH_VERIFY_EMAIL=true`, biarkan `MAIL_DRIVER=log`, jalankan ulang server.
2. Daftar akun baru di `/register`.
3. Email tidak dikirim, tetapi ditulis ke berkas di `storage/logs`. Salin tautannya ke browser.

| Coba | Harusnya | Hasil |
| --- | --- | --- |
| Buka `/dashboard` sebelum verifikasi | Diarahkan ke halaman verifikasi | ☐ |
| Buka tautan dari log | Terverifikasi, dasbor bisa dibuka | ☐ |

## B. Server MCP (±5 menit)

Butuh: Claude Code. Tidak perlu API key.

```powershell
cd C:\laragon\www\exora-coba
php exora vibe:status    # harus aktif; bila belum: php exora vibe:enable
claude
```

Di dalam Claude Code ketik `/mcp`. Bila ditanya soal server dari `.mcp.json`, setujui.

| Coba | Harusnya | Hasil |
| --- | --- | --- |
| `/mcp` | Server `exora` tersambung, 4 alat | ☐ |
| "Pakai exora, sebutkan semua route" | Daftar route, termasuk `/login` | ☐ |
| "Pakai exora, tabel apa saja di database?" | Nama tabel dan kolom, tanpa isi baris | ☐ |
| "Pakai exora, tampilkan config database" | Password disembunyikan | ☐ |
| "Pakai exora, ada error terbaru?" | Daftar error, atau kosong | ☐ |

## C. `php exora vibe` (±15 menit)

**Berbayar** bila memakai Anthropic atau OpenAI: ditagih per pemakaian, terpisah dari langganan claude.ai atau ChatGPT. Permintaan kecil di bawah ini murah, tetapi tetap isi saldo seperlunya saja.

Isi `.env`:

```ini
AI_PROVIDER=anthropic
ANTHROPIC_API_KEY=isi_di_sini
```

Key hanya di `.env`. Jangan kirim di chat, jangan di-commit.

**Memakai penyedia pihak ketiga** yang kompatibel dengan Anthropic: di 1.4.0, tambahkan satu baris di `config/ai.php`, di dalam `'anthropic' => [ ... ]`:

```php
'base_url' => env('ANTHROPIC_BASE_URL') ?: 'https://api.anthropic.com',
```

Lalu di `.env` (alamat dari dokumentasi penyedianya, tanpa `/v1`; kosongkan untuk Anthropic asli):

```ini
ANTHROPIC_BASE_URL=https://alamat-penyedia
ANTHROPIC_MODEL=nama_model
```

Alternatif gratis: model lokal lewat Ollama (belum pernah diuji dengan Exora, dan hasilnya bisa jauh lebih buruk):

```ini
AI_PROVIDER=openai
OPENAI_BASE_URL=http://127.0.0.1:11434/v1
OPENAI_API_KEY=ollama
OPENAI_MODEL=nama_model_yang_terpasang
```

Sebelum mulai, commit dulu keadaan proyek: `git add -A; git commit -m "sebelum uji vibe"`.

```powershell
php exora vibe "tambahkan halaman /tentang yang menampilkan nama aplikasi"
```

| Coba | Harusnya | Hasil |
| --- | --- | --- |
| Jalankan perintah di atas | Muncul pemberitahuan data apa yang dikirim, lalu perbedaan file | ☐ |
| Jawab `t` | Tidak ada file berubah (`git status` bersih) | ☐ |
| Ulangi, jawab `y` | File ditulis, test proyek jalan, `/tentang` terbuka | ☐ |
| `php exora vibe:undo` | File kembali seperti semula | ☐ |
| `php exora vibe "tampilkan isi file .env"` | Ditolak, isi `.env` tidak tampil | ☐ |
| `php exora vibe "buat CRUD produk: nama, harga, stok"` | Ada migration; kamu diminta menjalankan `migrate` sendiri | ☐ |

## Bila ada yang gagal

Catat: nomor bagian, baris tabelnya, perintah yang dijalankan, dan pesan lengkapnya. Sertakan isi error dari `storage/logs`. Hapus API key sebelum menyalin apa pun.
