# Console

Jalankan `php exora list` untuk melihat semua perintah.

| Command | Fungsi |
| --- | --- |
| `new <dir>` | Membuat aplikasi baru dari skeleton |
| `serve [--host=] [--port=]` | Server lokal PHP |
| `list` | Daftar perintah |
| `make:controller`, `make:model`, `make:migration`, `make:seeder` | Generator |
| `make:request`, `make:policy`, `make:factory`, `make:test`, `make:command` | Generator |
| `make:middleware`, `make:job`, `make:agent`, `make:tool` | Generator |
| `migrate`, `migrate:rollback`, `migrate:status` | Skema database |
| `db:table <table>` | Inspeksi kolom tabel |
| `route:list` | Daftar route |
| `config:cache`, `view:clear`, `key:generate` | Optimasi dan kunci aplikasi |
| `queue:work`, `queue:failed`, `queue:retry`, `queue:flush` | Queue |
| `schedule:run`, `schedule:list` | Scheduler |
| `docs:check` | Memeriksa lokasi, nama file, daftar isi dokumentasi, dan format changelog |

## Database: mulai dari awal

```bash
php exora migrate                     # jalankan migration yang belum jalan
php exora migrate --seed              # lalu isi data awal
php exora migrate --pretend           # tampilkan SQL-nya saja
php exora migrate:fresh --seed        # HAPUS semua tabel, migrate ulang, isi data
php exora migrate:refresh --seed      # rollback semua lewat down(), migrate ulang
php exora migrate:refresh --step=2    # hanya dua migration terakhir
php exora migrate:reset               # rollback semua
php exora db:wipe                     # hapus semua tabel saja
php exora db:seed --class=ProductSeeder
php exora db:table products           # kolom, tipe, index, foreign key
```

`fresh`, `refresh`, `reset`, `wipe`, dan seed menolak jalan di production tanpa
`--force`. `--pretend` menahan perintah yang lewat Exora; panggilan langsung ke
`getPdo()` di dalam migration tetap dijalankan.

## Dokumentasi proyek

- Semua dokumentasi ada di `docs/`; pengecualian `README.md`, `AGENTS.md`, `CHANGELOG.md` di root.
- Nama file huruf kecil dengan tanda hubung; catatan keputusan bernomor empat digit di `docs/05-keputusan/`.
- `php exora docs:check` bisa dijalankan di CI.
- Panduan framework ini disertakan dalam paket sesuai versinya sehingga update tidak menimpa `docs/` milik aplikasi.

## down dan up

```bash
php exora down                       # halaman perbaikan (503)
php exora down --secret=masuk-admin --retry=300
php exora up
```

`down` menampilkan alamat rahasia. Membukanya membuat browser itu bisa memakai
aplikasi seperti biasa selama 12 jam; yang lain tetap melihat halaman
`resources/views/errors/503.exo.php`. Keadaannya disimpan di `storage/down.json`.

## db:backup

```bash
php exora db:backup              # storage/backups/mysql-20261224-093000.sql
php exora db:backup --keep=14    # simpan 14 terbaru
php exora db:backup --path=D:/cadangan/toko.sql
```

SQLite disalin langsung. MySQL memakai `mysqldump` dan PostgreSQL memakai
`pg_dump`; kalau tidak ada di `PATH`, beri `--binary=/jalur/lengkap`. Kata
sandi tidak muncul di daftar proses.

File cadangan berisi **seluruh data**: jangan ditaruh di `public/`, dan pindahkan
salinannya ke komputer lain. Mengembalikannya (mengganti data yang ada):

```bash
mysql -u root -p toko < cadangan.sql
psql -U postgres -d toko_baru -f cadangan.sql      # ke database kosong
copy cadangan.sqlite storage\database.sqlite       # matikan aplikasi dulu
```

Terjadwal, di `routes/console.php`:

```php
$schedule->call(fn () => exec('php exora db:backup --keep=14'))->dailyAt('01:00');
```

## tinker

```bash
php exora tinker
> User::count()
= 3
> $user = User::find(1)
> exit
php exora tinker --execute="now()->translate()"
```

Model di `App\Models` bisa disebut nama pendeknya. Di production harus memakai
`--force`, karena perubahannya mengenai data asli.

## Tanggal

```php
now()->translate('l, j F Y');              // Kamis, 24 Desember 2026
today()->addMonths(1)->endOfMonth();
Date::parse($order->created_at)->ago();    // 3 hari yang lalu
```

`Exora\Core\Support\Date` adalah `DateTimeImmutable`; kolom dengan cast `date`
atau `datetime` sudah berupa `Date`. Zona waktu diatur `APP_TIMEZONE`
(`config/app.php`, kunci `timezone`).

## Halaman admin

`php exora make:admin Product name:string price:integer` seperti `make:crud`, tetapi halamannya ada di `/admin/products`, hanya untuk admin, dengan pencarian dan urutan kolom. `php exora admin:add <email>` menunjuk admin. Lihat panduan Session & Auth.

## make:crud

```bash
php exora make:crud Product name:string price:integer note:text? active:boolean
php exora migrate
```

Membuat model, migration, form request, controller, halaman daftar dan form,
route, menu dasbor, dan test. Semua isian divalidasi.

Tipe field: `string`, `text`, `integer`, `decimal`, `boolean`, `date`,
`datetime`, `email`. Akhiran `?` berarti boleh kosong. Tanpa field, dipakai
`name:string description:text?`.

| Opsi | Arti |
|---|---|
| `--api` | Controller JSON di `/api/...`, tanpa halaman (dengan login: perlu token) |
| `--public` | Tanpa login: **siapa pun bisa mengubah datanya** |

File yang sudah ada tidak pernah ditimpa. Dengan login, **semua pengguna
melihat dan bisa mengubah semua data**; untuk membatasi per pemilik, tambahkan
kolom `user_id` dan pakai `make:policy`.

## Perintah sendiri

```bash
php exora make:command SendDigest                 # app:send-digest
php exora make:command SendDigest --command=digest:send
```

Semua kelas di `app/Console/Commands` otomatis terdaftar, dan isi
konstruktornya diambil dari container.

## Asisten AI (vibe coding)

Mati secara bawaan. Menyiapkan proyek untuk asisten coding seperti Claude Code
atau Cursor, tanpa API key:

```bash
php exora vibe:enable      # hanya saat APP_ENV=local
php exora vibe:status
php exora vibe:disable
```

`vibe:enable` menambahkan bagian bertanda di `AGENTS.md` (isi Anda yang lain
tetap) dan menulis `docs/06-ai/exora-guide.md` sesuai versi yang terpasang:
perintah, letak berkas, pola kode, dan aturan keamanan. **Commit keduanya.**
Setelah `composer update`, jalankan lagi; `vibe:status` memberi tahu kalau sudah
usang. Installer juga menanyakannya (`--vibe`, `--no-vibe`).

Kalau proyek punya `CLAUDE.md`, tambahkan baris `@AGENTS.md` di dalamnya.

Aturan di berkas itu adalah petunjuk untuk asisten, bukan pembatas teknis:
tetap periksa perubahan yang dibuatnya.

### Server MCP

`vibe:enable` juga menulis `.mcp.json`, sehingga asisten yang mendukung MCP
(Claude Code membacanya dari akar proyek) bisa menjalankan `php exora vibe:mcp`
dan bertanya langsung ke proyek:

| Alat | Isi |
| --- | --- |
| `list_routes` | method, URI, nama, action, middleware |
| `database_schema` | tabel dan kolom; **tidak pernah isi baris** |
| `config` | konfigurasi yang berlaku, rahasia disamarkan |
| `recent_errors` | error terbaru di `storage/logs` |

Semuanya hanya membaca, dan hanya melayani saat `APP_ENV=local` dan vibe aktif.
Untuk Cursor, salin isi `.mcp.json` ke `.cursor/mcp.json`. `php` harus ada di
`PATH` aplikasi asistennya.

**Yang dibaca asisten dikirim ke penyedia AI-nya.** Rahasia di `.env`, alamat
email, dan token panjang disamarkan, tetapi pesan error bisa memuat data lain
yang tidak bisa dikenali. Jangan menyalakannya pada salinan data pelanggan.

### Checkpoint dan undo

```bash
php exora vibe:checkpoint "tambah fitur produk"   # simpan keadaan sekarang
php exora vibe:undo                                # kembali ke checkpoint terakhir
php exora vibe:checkpoints                         # daftar
php exora vibe:undo 20261224-101500-ab12           # kembali ke yang tertentu
```

`vibe:undo` menampilkan file yang akan dikembalikan dan **dihapus** (file yang
dibuat sesudah checkpoint, termasuk buatanmu sendiri), lalu bertanya. Keadaan
sebelum undo ikut disimpan, jadi undo bisa dibatalkan. `--force` melewati
pertanyaan. Perintah ini tetap jalan saat kode aplikasi sedang rusak, dan tidak
butuh git.

- **Hanya file, bukan database.** Bila migrasi sudah dijalankan, jalankan
  `migrate:rollback` sebelum undo.
- Tidak disalin dan tidak disentuh: `.env`, `vendor/`, `node_modules/`,
  `storage/`, database SQLite, kunci (`*.pem`, `*.key`), link folder, dan file di
  atas 5 MB.
- Disimpan di `storage/vibe/` (tidak masuk git), 30 checkpoint terakhir.
- Proyek dari 1.3.0: salin file `exora` dari skeleton 1.4.0 agar undo tetap jalan
  saat `bootstrap/app.php` atau sebuah provider rusak.

### Perintah `vibe`

```bash
php exora vibe "tambahkan nomor telepon pada pelanggan"
```

AI membaca proyek, mengusulkan perubahan, lalu menampilkan perbedaannya. Tidak
ada yang ditulis sebelum kamu menjawab `y`; penghapusan file ditanya satu per
satu. Sebelum menulis dibuat checkpoint, dan sesudahnya sintaks serta test
dijalankan (`--no-test` untuk melewati).

Perlu API key (`ANTHROPIC_API_KEY`, atau `AI_PROVIDER=openai` dengan
`OPENAI_API_KEY`), `APP_ENV=local`, vibe aktif, dan terminal. **Setiap
permintaan berbayar** sesuai tarif providermu; jumlah token ditampilkan.

- AI **tidak bisa menjalankan perintah**: migrasi dan `composer` kamu jalankan
  sendiri.
- AI tidak bisa membuka `.env`, `vendor/`, `storage/`, file berawalan titik,
  kunci, atau database. Nilai rahasia `.env` yang tertulis di kode disamarkan.
- File yang dibaca AI dikirim ke provider. Jangan menaruh data pelanggan di
  dalam kode.
- **Baca perbedaannya sebelum setuju.** Menjalankan test berarti menjalankan
  kode yang baru ditulis AI di komputermu.

## make:crud dan make:admin

```
php exora make:admin Car name:string price:decimal state:choice:new,sold branch:belongs
php exora make:admin Car          # model Car sudah ada: kolom dibaca dari tabel
```

- `choice:a,b` menjadi pilihan; `branch:belongs` menjadi kolom `branch_id`, relasi
  `branch()`, dan pilihan dari tabel `branches`. `owner:belongs:User` menunjuk
  model lain.
- Pilihan dari tabel lain hanya memuat 50 baris pertama; kotak pencariannya
  bertanya ke server (`options()` di controller) berdasarkan kolom `name`,
  `title`, `label`, atau `code`. Hanya kunci dan label itu yang dikirim. Di
  halaman sendiri: `Exora\Database\Orm\Choices::for(Branch::class, $search)`.
  Butuh JavaScript (`public/js/app.js`).
- Model dan form request yang sudah ada tidak diubah.
- Controller halaman admin ada di `app/Http/Controllers/Admin/`.

## Field `money`, `image`, dan `file`

```
php exora make:admin Car name:string price:money fee:money:USD photo:image? permit:file
```

- `money`: disimpan sebagai angka, ditampilkan dengan mata uang aplikasi.
  `money:USD` memberi mata uang sendiri untuk field itu.
- `image`: JPG, PNG, WebP, GIF, atau BMP; diperkecil hingga 1600 piksel bila ada GD.
- `file`: pdf, jpg, png, doc, docx, xls, xlsx, csv, txt, atau zip.

Berkas disimpan di `storage/app` (bukan `public/`) dan hanya bisa dibuka lewat
halaman itu, dengan hak akses yang sama. Batas 8 MB; naikkan juga
`upload_max_filesize` dan `post_max_size` di `php.ini` bila lebih kecil.

Setiap daftar punya halaman detail dan tombol **Ekspor** (Excel, mengikuti
pencarian, maksimal 10.000 baris).

## Mata uang

```
APP_CURRENCY=IDR
```

Semua kode ISO 4217 dikenal, dengan simbol dan jumlah desimalnya. Tanpa diisi:
`IDR` bila `APP_LOCALE=id`, selain itu `USD`. Di kode:

```php
use Exora\Core\Support\Format;

Format::money(27500000);          // Rp 27.500.000
Format::money(1250.5, 'EUR');     // € 1.250,50
```

Ini hanya format tampilan; tidak ada konversi kurs.
