# Changelog

Semua perubahan penting Exora Framework dicatat di file ini.

Format mengikuti [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) dan [Semantic Versioning](https://semver.org/). Gunakan hanya bagian **Ditambah**, **Diubah**, **Diperbaiki**, dan **Dihapus**.

## [1.12.0] - 2026-12-30

### Ditambah

- Job dengan `$afterCommit = true` dikirim setelah transaksi commit, dan batal
  bila rollback.
- `withoutOverlapping($menit)` mengatur lama lock tugas terjadwal.
- Adapter Svelte menerima `mount` dan `unmount`, sehingga berjalan di Svelte 5.

### Diubah

- `@exora/react` meminta `createElement` di opsinya, kecuali `React` tersedia
  global.
- Method model yang bukan relasi tidak lagi dipanggil lewat properti.
- Nilai `.env` dalam tanda kutip (`"true"`, `"null"`) tetap teks.
- Container meneruskan error dari dependensi yang gagal dibuat, bukan mengisi
  parameternya dengan `null`.
- `Response::stream()` menjalankan callback saat response dikirim, setelah
  session disimpan; stream-nya tidak bisa di-seek.
- Parameter route `int`/`float` yang tidak cocok menjadi 404.
- Argumen tool AI divalidasi terhadap seluruh schema.

### Diperbaiki

- Membaca properti, `with()`, `whereHas()`, dan `withCount()` tidak lagi bisa
  menjalankan method model yang bukan relasi (mis. `$car->forceDelete`).
- `save()`, `delete()`, `increment()`, dan `refresh()` memakai primary key asli
  baris itu; mengubah `id` tidak lagi menimpa baris lain. Key auto-increment
  tidak pernah diubah oleh `save()`.
- `commit()` yang gagal tidak lagi membiarkan transaksi terbuka.
- Transaksi yang ditinggalkan sebuah job dibatalkan oleh worker, sehingga tulisan
  job berikutnya tetap ter-commit.
- Route web kini mengirim cookie `XSRF-TOKEN`, sehingga `post`, `put`, `delete`,
  dan `stream` pada client JavaScript tidak lagi ditolak 419.
- PostgreSQL: transaksi yang sudah batal karena query gagal kini melempar error
  saat commit, bukan di-rollback diam-diam.
- Koneksi yang diputus server disambung lagi di luar transaksi, sehingga
  worker yang lama diam tidak berhenti.
- `find()` dan `findOrFail()` mencari di `$primaryKey` model, bukan selalu di `id`.
- `sync()` dan `attach()` berjalan dalam satu transaksi: satu id gagal tidak
  meninggalkan pivot setengah tertulis.
- `?page=` yang sangat besar menampilkan halaman kosong, bukan error 500.
- `migrate:rollback` di SQLite dan PostgreSQL transaksional: `down()` yang gagal
  tidak meninggalkan skema setengah terhapus.
- Eager load atas puluhan ribu induk dan `insert`/`upsert` massal dipecah menjadi
  beberapa query, tidak lagi gagal "too many variables".
- Dua `migrate` bersamaan di MySQL tidak lagi menjalankan migration yang sama dua
  kali: yang kedua menunggu.
- `queue:retry` melewati job yang kelas atau datanya sudah tidak ada; job itu
  tetap tercatat di failed jobs.
- Windows: menulis session dan cache tidak lagi gagal saat request lain sedang
  membaca berkasnya.
- Berkas cache yang sudah kedaluwarsa dibersihkan sesekali saat menulis.
- Kredensial dengan pengenal `null` atau kosong tidak lagi mengembalikan user pertama.
- Ability yang didefinisikan dengan `Gate::define()` tidak lagi dikalahkan oleh
  satu-satunya policy yang terdaftar.
- Parameter route bertipe `int`/`float` yang tidak cocok (`/users/abc`) menjadi
  404, bukan error 500.
- Header `Host` yang rusak tidak lagi membuat fatal error sebelum aplikasi
  jalan; nama server dipakai sebagai gantinya.
- `Uploads::response()` mengirim berkas disk lokal langsung dari disk, tanpa
  memuatnya penuh ke memori.
- Tanggal berisi byte NUL gagal validasi pada `date` dan `date_format`.
- Rule dengan dua `*` (`items.*.tags.*`) memeriksa setiap elemen dan tidak lagi
  menolak data yang benar.
- Template terkompilasi diganti secara atomik, sehingga request lain tidak
  menjalankan berkas yang baru setengah tertulis.
- Email yang sudah diterima server tidak lagi dianggap gagal (dan dikirim ulang)
  hanya karena `QUIT` gagal.
- Argumen tool AI divalidasi terhadap seluruh schema (rentang, `enum`, nilai
  bersarang, `additionalProperties`), bukan hanya tipe tingkat atas.
- Tool yang berhasil tidak lagi dilaporkan gagal bila hasilnya sulit di-encode,
  dan `timeout()` agent membatasi juga request HTTP-nya.
- Client JavaScript tidak mengirim token CSRF ke origin lain.
- Jawaban `visit()` yang lambat tidak lagi menimpa halaman yang lebih baru.
- Halaman hasil `make:crud`/`make:admin`: foto yang rusak atau terlalu besar menjadi
  pesan validasi, bukan error 500.
- Ekspor Excel hasil generator menulis keterangan bila berhenti di 10.000 baris.
- `primary()` di `Schema::table()` tidak lagi diabaikan (SQLite melempar error);
  SQLite kini mendukung `integer()->autoIncrement()` dan menghapus kolom yang
  berindeks.
- `before()` yang gagal tidak lagi mengunci tugas satu jam.
- Adapter React tidak lagi memanggil komponen sebagai fungsi (hooks rusak).
- `required_unless` yang membandingkan dengan array tidak lagi memunculkan
  "Array to string conversion".

## [1.11.0] - 2026-12-29

### Ditambah

- Semua mata uang ISO 4217: `APP_CURRENCY`, `Format::money()`, tipe field `money`.
- Tipe field `image` dan `file` di `make:crud` dan `make:admin`.
- Halaman detail dan ekspor Excel pada halaman hasil generator.

### Diubah

- Di HP, daftar hasil generator menampilkan kartu ringkas: foto, judul, harga,
  dan empat field; sisanya di halaman detail.

### Diperbaiki

- `FormRequest` dan `$request->validate()` tidak melihat berkas yang diunggah.

## [1.10.0] - 2026-12-29

### Ditambah

- Token API bernama dengan izin dan masa berlaku: `token:create`, `token:list`,
  `token:revoke`, middleware `ability`.
- `signed_url()` dan middleware `signed`; middleware `confirm` untuk meminta
  password lagi.
- `user:create`, `AUTH_REGISTRATION`, batas tebakan per akun.
- Tipe field `url` dan `phone` di `make:crud` dan `make:admin`; format angka dan
  tanggal (`Exora\Core\Support\Format`).

### Diubah

- Daftar `make:crud` bisa dicari dan diurutkan seperti `make:admin`.
- Halaman pertama hasil generator masuk menu cepat di HP.
- Session berakhir 7 hari setelah login.
- Proyek baru: `script-src 'self'`, `.htaccess` di akar, alamat email lama diberi
  tahu saat diganti.

### Diperbaiki

- Aturan `regex` yang berisi koma terpotong.
- Header `X-Powered-By` tidak lagi dikirim.

## [1.9.1] - 2026-12-29

### Ditambah

- Aturan `uncommon_password`.

### Diubah

- `url` hanya menerima `http` dan `https`.
- `X-Forwarded-*` diabaikan bila `TRUSTED_PROXIES` kosong.
- `make:crud` menolak `belongs:User`.

### Diperbaiki

- Keamanan: `throttle` bisa dilewati dengan header `Authorization` acak.
- Keamanan: token API tetap hidup setelah password diganti.
- Keamanan: alat MCP menampilkan PIN, sandi, dan data pribadi dari config dan log.
- Keamanan: validasi gagal bisa mengalihkan ke situs luar, dan menyimpan PIN atau nomor kartu di session.
- Keamanan: waktu login menunjukkan email yang terdaftar.
- Kolom aksi tabel hasil generator tidak lagi keluar layar.
- Label yang belum diterjemahkan tidak lagi diisi teks Inggris di `lang/id.php`.

## [1.9.0] - 2026-12-29

### Ditambah

- ORM: scope lokal, `firstOrNew`, `firstOrCreate`, `updateOrCreate`, `increment`, `decrement`, `touch`, `replicate`, `wasChanged`, `getChanges`, `load`, `loadMissing`.
- Relasi `morphOne`, `morphMany`, `morphTo`, `hasOneThrough`, `hasManyThrough`.
- Query: `whereDate`, `whereMonth`, `whereYear`, `orderByRaw`, `havingRaw`, `selectSub`, `fromSub`, `whereColumn` dua argumen.
- Method koleksi dan `links()` pada paginator.
- Route model binding.
- Aturan validasi tanggal pembanding, `uuid`, `starts_with`, `ends_with`, `decimal`, `enum`, `bail`, `prohibited`, `lowercase`, `timezone`, `mimetypes`, `dimensions`.
- Email: lampiran, CC, BCC.
- Middleware `throttle`.
- Peran dan izin: tabel `role_permissions` dan perintah `role:grant`, `role:revoke`, `role:list`, `role:assign`.
- Helper `abort`, `dd`, `dump`, `asset`, `url`, `back`, `trans_choice`, `data_get`, `optional`, `retry`, `tap`, `method_field`, `bcrypt`, `encrypt`, `decrypt`, `report`, `public_path`, `storage_path`.
- View: `@checked`, `@selected`, `@disabled`, `@readonly`, `@required`, `@once`, dan `<x-nama>`.
- `queue:work --sleep/--tries/--memory` dan `queue:restart`.
- `make:admin`: model yang sudah ada, field `choice` dan `belongs`.
- Saran perintah saat salah ketik.
- Pencarian ke server untuk pilihan `belongs` (`Choices`), 50 baris per muat.
- Peringatan di mode debug untuk `@direktif` yang tidak dikenal.

### Diubah

- Controller `make:admin` dibuat di `app/Http/Controllers/Admin/`.
- Daftar hasil `make:crud` memakai `links()`.

### Diperbaiki

- Timeout job kini menghentikan job, juga di Windows, sehingga tidak berjalan dua kali.
- Direktif yang menempel pada blok yang dilindungi kini dikompilasi.
- `lang:check` bersih setelah `make:crud` dan `make:admin`.

## [1.8.0] - 2026-12-28

### Ditambah

- `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe`, dan `ai:table`.
- `migrate --seed` dan `--pretend`; `db:seed --class=Nama`.
- `db:table` menampilkan tipe, index, dan foreign key.
- `ai.conversations = database` untuk menyimpan percakapan AI.
- `upsert`, `insertOrIgnore`, `updateOrInsert`, `when`, `whereExists`, `union`.
- `transaction($callback, attempts: 3)` dan `UniqueConstraintViolationException`.
- `whereHas`, `doesntHave`, `withCount`, dan event model.
- Schema: `change()`, `dropIndex`, `dropUnique`, `dropForeign`, juga di SQLite.
- `ValidationException::errors()`; `whereBetween` menerima array.
- Aplikasi baru: `TestCase` dengan `actingAs`, upload, header, JSON, dan `assertSessionHasErrors`.

### Diperbaiki

- `lockForUpdate()` tidak lagi hilang pada `sum()`, `avg()`, `min()`, `max()`, dan `count()`.
- `paginate()` membaca halaman dari request yang sedang diproses.

### Diubah

- `selectRaw()` tanpa `select()` hanya memilih yang ditulis, tidak lagi `*` juga.
- PostgreSQL: agregat dengan `lockForUpdate()` melempar error.

## [1.7.0] - 2026-12-28

### Ditambah

- Kolom `mediumText` dan `longText` di `Blueprint`.
- Aplikasi baru: test untuk hapus akun, sambungan akun sosial, dan perubahan role.

### Diperbaiki

- `where('col', null)` mencari yang kosong; `where` dalam kurung jalan pada tabel beralias.
- `.env` bernilai kutip dengan komentar; parameter route di-decode.
- Validasi: `integer` memeriksa rentang; `unique` dan `exists` tidak jalan untuk nilai yang sudah salah.
- Session: cookie memakai `domain`; request bersamaan tidak lagi saling menimpa.
- Migrasi SQLite dan PostgreSQL yang gagal dibatalkan seluruhnya.
- MySQL: backslash pada `default()`, nama index panjang, tanggal setelah 2038.
- Antrean: job tidak lagi menyimpan salinan model (termasuk hash password).
- AI: dicoba ulang saat 429, 503, dan 529; pesan error streaming terbaca; `http_timeout` dipakai OpenAI.
- View: `@php(...)` sebelum blok `@php` tidak lagi merusak hasil.
- `LOG_LEVEL` berlaku untuk channel `stderr`.
- File rate limit yang kedaluwarsa dibersihkan.
- `install` di Windows menyembunyikan password database.
- `make:model` menolak nama yang tidak sah.
- Aplikasi baru: admin terakhir tidak bisa menghapus akunnya; memutus akun sosial
  meminta password; perubahan role tidak lagi mencatat perangkat dan IP admin.
- Bentuk jamak dan tunggal: `address`, `status`, `house`, dan sejenisnya.

### Diubah

- `Http::fake()` berpola melempar error untuk alamat yang tidak cocok.
- Template PDF menolak angka berformat.
- MySQL: `timestamp()` membuat kolom `datetime`.

## [1.6.2] - 2026-12-28

### Diperbaiki

- `php exora --version` ditolak sebagai opsi tidak dikenal sejak 1.6.1.
- `count()` dan `paginate()` benar dengan `groupBy` atau `distinct`.
- `save()` pada hasil `belongsToMany` tidak lagi gagal karena `pivot`.
- `allowColumns()` berlaku di dalam closure `where`.
- SQLite membuat foreign key untuk kolom yang ditambahkan lewat `Schema::table`.
- `validated()` hanya memuat kunci yang punya aturan, termasuk di dalam array;
  `required` menolak spasi saja; `date` menolak tanggal yang tidak ada.
- `Gate::forUser(null)` berarti tamu.
- Cache file: `increment` mempertahankan masa berlaku, dan aman dipakai bersamaan.
- Job yang tidak bisa dibaca dipindahkan ke `failed_jobs`.
- Scheduler: `7`, `sun`, `jan`, dan `5/10` jalan; tanggal dan hari memakai "atau";
  perintah yang gagal dilaporkan; `withoutOverlapping` menjaga job antrean.
- AI: error di tengah streaming dilempar; hasil tool tersimpan saat agent berhenti.
- Excel: total kolom `DECIMAL` tidak lagi 0.
- AI: `ProviderException` dan `ToolExecutionException` bisa dimuat otomatis.
- `select()` setelah `selectRaw()` tidak lagi menyisakan nilai lama.
- `make:migration add_x_to_y_table` membuat migration untuk tabel `y`.

### Diubah

- `update()` dan `delete()` dengan `limit`, `offset`, atau `join` melempar error.
- Ekspresi cron yang tidak bisa dibaca ditolak saat didaftarkan.
- `schedule:run` keluar dengan kode 1 bila ada tugas yang gagal.
- `key:generate` butuh `--force` bila `APP_KEY` sudah ada.
- `runInBackground()` dan `$maxExceptions` ditandai usang: tidak berefek.

## [1.6.1] - 2026-12-28

### Ditambah

- `php exora config:clear`, `lockForUpdate()`, setelan `auth.model`, dan directive
  `@auth`, `@guest`, `@can`, `@cannot`, `@csrf`.

### Diubah

- Perintah menolak opsi yang tidak dikenal; `migrate:rollback` dan `db:seed` di
  production wajib `--force`.

### Diperbaiki

- `orWhere` tidak lagi menembus soft delete, `chunk()`, dan `find()`.
- `select('a', 'b')` mengambil semua kolom yang disebut.
- Insert banyak baris menaruh nilai menurut nama kolom.
- JSON `User` tidak lagi memuat hash password dan token.
- Riwayat percakapan AI tidak lagi berlipat setiap giliran.
- `config:cache` membaca ulang berkas konfigurasi.
- `--help` tidak lagi menjalankan perintahnya.
- Job antrean yang selesai tetapi lambat tidak dijalankan ulang.
- Beberapa worker antrean di MySQL tidak lagi saling mengunci.
- `@auth` dan kawan-kawan tidak lagi tercetak apa adanya.

## [1.6.0] - 2026-12-28

### Diubah

- Tampilan bawaan lebih ringkas: menu samping berikon yang bisa diciutkan,
  navigasi bawah dan tabel berbentuk daftar di HP, pengaturan dua kolom, dan
  pengaturan bahasa serta tema dalam satu menu. Halaman `make:crud` dan
  `make:admin` mengikuti.
- Halaman Tentang menjelaskan isi Exora dan menaut ke repositorinya di GitHub.
- Menghapus pengguna di panel admin memakai kotak konfirmasi.

### Diperbaiki

- `@include` dengan data: data yang dikirim kini menang atas variabel bernama
  sama di halaman induk. Akibat bug ini isian password di halaman Keamanan
  berlabel "Google".

## [1.5.0] - 2026-12-26

### Ditambah

- Masuk dengan Google dan GitHub (OAuth, dengan PKCE), serta sambungkan atau
  putuskan dari halaman Keamanan.
- Panel admin: peran admin, halaman Pengguna, `php exora admin:add`, dan
  `php exora make:admin`.
- Hasil perintah `php exora` tampil sebagai baris bertitik selebar terminal;
  migration dan seeder disertai lamanya.
- Enam tema warna yang bisa dipilih pengunjung: `APP_THEME` dan
  `APP_THEME_PICKER`.

### Diubah

- Tampilan lebih nyaman di mata: hitam-putih dengan kontras yang lebih lembut,
  menu samping tidak lagi hitam pekat, dan kartu dasbor tanpa garis kotak-kotak.
  Proyek lama tidak berubah; untuk mengambilnya, salin `public/css/app.css`.

## [1.4.2] - 2026-12-26

### Ditambah

- `TRUSTED_PROXIES`: alamat pengunjung yang benar di belakang reverse proxy
  atau Cloudflare.
- `LOG_DAYS`: log harian yang sudah lama dihapus.
- CI di Windows, dan uji proyek baru di belakang Apache.

### Diperbaiki

- `redirect()->back()` mengikuti `Referer` ke situs mana pun.
- Windows: `storage:link` yang dijalankan ulang bisa menganggap tautan yang
  benar sebagai salah.

## [1.4.1] - 2026-12-26

### Diubah

- `php exora install`: jenis database cukup dipilih; host, port, user, dan
  password ditanya hanya bila koneksi gagal. Database yang belum ada langsung
  dibuat, dan migrate ditanyakan (`--migrate`, `--no-migrate`).
- `php exora vibe` menyebut alamat tujuan sebelum mengirim data.

### Ditambah

- `--db-host`, `--db-port`, `--db-name`, `--db-user`.
- `ANTHROPIC_BASE_URL` dan `ANTHROPIC_AUTH` untuk penyedia yang kompatibel.
- Panduan menjalankan di Apache dan nginx; peringatan `doctor` bila
  `public/.htaccess` tidak ada.

### Diperbaiki

- Apache menjawab 404 untuk semua route selain `/`: skeleton tidak punya
  `public/.htaccess`.
- Akun contoh tidak dibuat lewat `exora new` walau `APP_ENV=local`.

## [1.4.0] - 2026-12-24

Panduan pindah dari 1.3.x: `packages/console/resources/docs/17-upgrade.md`.

### Ditambah

- `php exora install` menawarkan membuat database MySQL/PostgreSQL yang belum
  ada, juga lewat `--create-db`.
- `install` menanyakan bahasa, mode ketat, dan repo Git (`--lang`, `--strict`,
  `--git`); nama database diambil dari nama folder proyek.
- Paket terpisah `exora/installer`: `exora new nama-proyek`.
- Verifikasi email (mati sampai `AUTH_VERIFY_EMAIL=true`) dengan middleware
  `verified`.
- Verifikasi dua langkah dengan aplikasi autentikator dan kode cadangan
  (`AUTH_TWO_FACTOR=true`), `two-factor:disable`, dan `QrCode::svg`.
- Redis untuk cache, antrean, dan session, tanpa ekstensi PHP (`redis()`,
  `config/redis.php`).
- Disk S3 dan layanan sejenis, dengan `temporaryUrl()`, tanpa paket tambahan.
  `storage()` sekarang bertipe `Exora\Storage\Disk`.
- `vibe:enable`, `vibe:status`, `vibe:disable`: `AGENTS.md` dan panduan sesuai
  versi untuk asisten AI; installer menawarkannya.
- Server MCP lokal (`vibe:mcp`), hanya membaca: route, skema database, config
  tanpa rahasia, dan error terbaru.
- `vibe:checkpoint`, `vibe:checkpoints`, dan `vibe:undo`: mengembalikan file
  proyek (bukan database), juga saat aplikasinya sedang rusak.
- `php exora vibe "..."`: AI mengusulkan perubahan, ditulis hanya setelah
  disetujui, dengan checkpoint dan test.
- HTTP client (`Http::get`, `post`, `retry`, `fake`).
- Notifikasi lewat email, database, dan webhook, bisa lewat antrean
  (`make:notification`, `notification:table`).
- `route:cache` / `route:clear`, `db:backup`, dan `tinker`.
- Pembantu tanggal `now()`, `today()`, dan `Date` berbahasa Indonesia/Inggris;
  zona waktu lewat `app.timezone`.
- Header keamanan bawaan, CORS untuk API (tertutup sampai `CORS_ORIGINS` diisi).
- `php exora down` / `up` dengan jalan masuk rahasia.
- `make:crud`: model sampai test untuk satu data, dengan validasi.
- `make:request`, `make:policy`, `make:factory`, `make:test`, dan `make:command`.
- Form request: aturan dan izin satu form, diperiksa sebelum controller.
- Factory model, dan policy yang dikenali dari namanya.
- Perintah di `app/Console/Commands` otomatis terdaftar.

### Diubah

- Aplikasi tidak bisa lagi dipasang dalam frame situs lain (`X-Frame-Options`);
  matikan di `config/security.php` bila perlu.
- Proyek baru tidak lagi memakai `declare(strict_types=1)` kecuali dipilih.
  Proyek lama tidak berubah.

### Diperbaiki

- AI: structured output Anthropic tidak pernah mengembalikan hasil, dan balasan
  model yang berpikir tidak dikirim utuh saat memakai tool.
- `Gate::authorize()` yang menolak menjadi 403, bukan error 500.
- `findOrFail()` yang tidak menemukan data menjadi 404, bukan error 500.
- `make:migration create_posts_table` memakai tabel `posts`, bukan `create_posts_tables`.
- Saat koneksi gagal, `install` tidak lagi mengulang semua pertanyaan: pilih
  coba lagi, ganti nama, ubah akses, atau ganti jenis database. Petunjuk tidak
  lagi tercetak dua kali.

## [1.3.0] - 2026-12-24

Panduan pindah dari 1.2.x: `packages/console/resources/docs/17-upgrade.md`.

### Ditambah

- `Pdf::make()`: membuat PDF tanpa Dompdf (teks, tabel dengan kepala berulang,
  gambar, kolom, kop, kaki halaman, nomor halaman, tema clean/bold/compact).
- Template PDF keuangan: faktur, penawaran, PO, surat jalan, nota kredit,
  kuitansi, bukti kas, pengingat bayar, slip gaji, rekap gaji, slip bonus;
  `make:pdf`, total, tanda tangan, cap, subtotal per kelompok, dan terbilang.
- Kertas struk 58/80 mm, QR dan barcode Code 128 buatan sendiri; template
  laporan keuangan, laporan stok dan penjualan, struk, sertifikat, dan surat.
- Font TTF sendiri di PDF (`Pdf::font()`): hanya huruf terpakai yang ditanam,
  teks tetap bisa disalin.
- `Excel::make()`: tema, judul, format angka/rupiah/persen/tanggal, total,
  freeze, filter, format bersyarat, daftar pilihan, pengaturan cetak, dan
  `Excel::formula()`.
- Excel: `groupBy()` dengan subtotal yang bisa dilipat, dan `splitSheets()`.
- Excel: `pivot()`, PivotTable asli Excel dari data sheet.
- Excel: `Excel::open()` untuk memecah kolom gabungan, `unpivot()`, memeriksa
  baris, pivot, dan impor bertahap; `Excel::sheets()`.
- `Exora\Image\Image`: perkecil, potong, dan simpan ulang gambar unggahan
  (butuh `gd`); data tersembunyi seperti GPS terbuang.
- Pengunjung bisa memilih bahasa: config `app.locales` dan cookie
  `exora_locale`.
- `php exora lang:add`, `lang:check`, dan `lang:translate` (opsional, memakai AI).
- Pesan validasi bahasa lain diambil dari `lang/{kode}.php` aplikasi.

### Diubah

- Baris terjemahan yang kosong menampilkan teks aslinya.
- Ekstensi `mbstring` kini wajib.

## [1.2.1] - 2026-12-24

### Diperbaiki

- Formulir yang melebihi `post_max_size` kini dijawab 413 "data terlalu besar",
  bukan "halaman sudah kedaluwarsa".

## [1.2.0] - 2026-12-24

Panduan pindah dari 1.0.x: `packages/console/resources/docs/17-upgrade.md`.

### Ditambah

- `php exora install`, `doctor`, `storage:link`, dan `db:seed`. Pesan error
  database kini disertai saran perbaikan.
- Export PDF: `Exora\Pdf\Pdf` (pasang `dompdf/dompdf` sendiri) dan
  `Response::download()`.
- Export, baca, dan impor XLSX serta CSV: `Exora\Excel\Excel`, tanpa pustaka
  tambahan. Impor memvalidasi setiap baris; bila ada yang salah, tidak ada
  yang disimpan.
- Input bernama `*password*` tidak lagi disimpan ke session setelah validasi
  gagal (sebelumnya hanya beberapa nama tertentu).
- `PasswordResetTokens` (disimpan sebagai hash, sekali pakai, berbatas waktu)
  dan `DatabaseUserProvider::updatePassword()`.
- Helper `__()` untuk terjemahan dan halaman error sendiri lewat `resources/views/errors/{status}`.
- Penyimpanan file (`exora/storage`, helper `storage()`) dan email (`exora/mail`, driver `log` dan `smtp`, helper `mailer()`).
- Dukungan PostgreSQL (`driver: pgsql`), diuji bersama SQLite dan MySQL.
- Middleware `guest` (`RedirectIfAuthenticated`, tujuan dari `auth.home`).
- `Route::get()` dan kawan-kawan (`Exora\Http\Route`); `$router->get()` tetap berlaku.
- `DefaultProviders::all()` dan `Exora\Console\Kernel`, supaya provider dan command bawaan tidak perlu didaftar satu per satu di proyek.
- `$errors` di semua view dan direktif `@error` / `@enderror`.
- Rule `current_password`.
- `retry_after` pada antrian database.
- `ViewFactory::share()` dan `Session::queueCookie()`.

### Diubah

- PHP minimal 8.3. PHP 8.2 tidak lagi didukung.
- Mengganti password kini mengakhiri sesi lain milik akun itu.
- Job yang dipesan lebih lama dari `retry_after` (bawaan 90 detik) diberikan
  lagi ke worker lain.
- Test JavaScript memakai Vitest 5 dan happy-dom 21 (menutup celah keamanan di
  versi lama).
- "Ingat saya" kini memakai cookie dan tabel `remember_tokens` (hanya hash yang disimpan). `SessionStoreAdapter::REMEMBER_KEY` dihapus.

### Diperbaiki

- Rule `exists` dan `unique` tidak lagi error di PostgreSQL untuk nilai yang tipenya tidak cocok.
- Job dengan properti private atau protected bisa disimpan di PostgreSQL.
- "Ingat saya" hilang begitu session berakhir.
- Job tersangkut selamanya bila worker mati di tengah proses.
- Password ikut tersimpan di session sebagai input lama setelah validasi gagal.

## [1.0.1] - 2026-12-23

### Ditambah

- Grup middleware (`HttpKernel::middlewareGroup()`), dipakai skeleton untuk `web`.
- `php exora new --dev` dan `scripts/e2e-new-project.sh` (dijalankan di CI).
- Ekstensi `fileinfo` menjadi kebutuhan.

### Diubah

Perlu tindakan saat upgrade:

- Tabel antrian tidak lagi dibuat saat boot. Salin migration `create_jobs_table` dari skeleton, lalu `php exora migrate`. Tabel yang sudah ada tidak perlu diubah.
- Skeleton memberi CSRF hanya pada grup `web`. Proyek lama: samakan `public/index.php` dengan skeleton.
- CSRF tidak lagi menerima token dari cookie.
- Tool AI yang butuh konfirmasi ditolak jika `confirmToolsWith()` tidak dipasang.
- `image` dan `mimes` memeriksa isi file; `svg` bukan lagi gambar, dan `mimes` menolak ekstensi yang tidak dikenal.
- `SessionConfig::$secure` menjadi `?bool`. Ganti `env('SESSION_SECURE', false)` di `config/session.php` menjadi `env('SESSION_SECURE')`.
- `php exora new` tidak lagi menulis repository `path` (pakai `--dev`).
- Semua paket berlisensi `MIT`.

### Diperbaiki

- Proyek baru tidak lagi crash karena folder `storage/` tidak ada.
- Database yang mati tidak lagi membuat semua perintah gagal.
- POST ke `/api/*` tidak lagi ditolak 419, dan error API dibalas JSON.
- Error 500 tercatat di `storage/logs`.
- Hitungan rate limiter tersimpan antar request.
- Sesi kedaluwarsa di server, dan ID sesi yang tidak dikenal diganti.
- Cookie sesi `Secure` otomatis saat HTTPS atau produksi.
- Detail exception tool tidak lagi dikirim ke provider AI.
- Contoh `ai-chat` hanya memberi riwayat kepada pemilik percakapan.

## [1.0.0] - 2026-12-23

### Ditambah

- **Fondasi (Fase 0–1):** monorepo `exora/*`, PHPUnit 11, PHPStan level 8, php-cs-fixer PSR-12, CI GitHub Actions, `exora/core` (Container, Config, Env, Events, Log, Crypto, Support) dan `exora/http` (Request/Response PSR-7, Router, Middleware, Exception Handler).
- **Data (Fase 2):** `exora/database` (Connection, Query Builder, Schema Builder, Migrator, Seeder, Model Active Record, relasi, eager loading) dan `exora/console` (CLI, generator, `migrate`, `route:list`, `config:cache`, `view:clear`, `key:generate`).
- **Web (Fase 3):** `exora/view`, `exora/validation`, `exora/session` (session + CSRF), `exora/auth` (guard, Gate, Policy, RateLimiter, Hash, Encrypter libsodium).
- **AI (Fase 4):** `exora/ai` — provider Anthropic dan OpenAI-compatible, streaming SSE, tool calling, structured output, percakapan, fake provider.
- **Pendukung (Fase 5):** `exora/cache`, `exora/queue` (sync/database, retry, backoff, failed jobs), `exora/scheduler` (`schedule:run`).
- **Frontend (Fase 6):** `@exora/client` (HTTP client + SSE), `@exora/adapter-core`, `@exora/react`, `@exora/vue`, `@exora/svelte`, kontrak halaman `inertia()` di sisi server.
- **Rilis (Fase 7):** skeleton proyek baru, `php exora new`, `php exora docs:check`, benchmark, dokumentasi framework di `packages/console/resources/docs/`.
- Contoh aplikasi: `examples/hello-world`, `examples/crud`, `examples/web`, `examples/ai-chat`, `examples/jobs`.

### Diubah

- Versi paket PHP dan JavaScript dinaikkan ke `1.0.0`.

### Diperbaiki

- Controller kini di-resolve lewat container sehingga constructor DI berfungsi.
- `Application::registerProviders()` menerima beberapa provider sekaligus (variadic).
- Cache TTL `0`/negatif langsung kedaluwarsa.
- Soft-delete write path memakai `withTrashed()` sehingga restore/force-delete bekerja.
- `BelongsToMany::attach()` menangani id skalar dengan benar.
