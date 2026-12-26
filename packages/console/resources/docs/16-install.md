# Instalasi dan pemeriksaan

## php exora install

```bash
php exora install                              # bertanya bila di terminal
php exora install --preset=api --db=pgsql      # tanpa bertanya
```

Yang ditanyakan, berurutan: bahasa, jenis proyek, database, mode ketat, dan
repo Git. Semuanya dijawab sebelum ada file yang diubah.

| Opsi | Nilai | Bawaan |
| --- | --- | --- |
| `--preset` | `auth`, `web`, `api` | `auth` |
| `--db` | `sqlite`, `mysql`, `pgsql` | `DB_CONNECTION` di `.env` |
| `--lang` | `id`, `en`, atau bahasa di `lang/` | `APP_LOCALE` di `.env` |
| `--strict` | pakai `declare(strict_types=1)` di file proyek | tidak |
| `--git` | buat repo Git dan commit pertama | tidak |
| `--create-db` | buat database MySQL/PostgreSQL bila belum ada | tidak dibuat |
| `--no-interaction` | jangan bertanya | otomatis bila bukan terminal |

Urutannya: buat `.env` dan `APP_KEY`, **coba koneksi database**, tulis
pengaturan, sesuaikan jenis proyek, jalankan migration. Bila koneksi gagal,
tidak ada file proyek yang diubah atau dihapus selain `.env` yang baru dibuat.

Tanpa bertanya, pengaturan MySQL/PostgreSQL dibaca dari `.env` atau variabel
lingkungan `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
Bila databasenya belum ada, tambahkan `--create-db`.

### Bila koneksi gagal

Di terminal, `install` menawarkan jalan keluar:

```
Apa yang dilakukan?
  1) Buat database "toko" (disarankan)
  2) Coba lagi
  3) Ganti nama database
  4) Ubah host, port, user, atau password
  5) Ganti jenis database (mis. SQLite)
  6) Keluar, lanjutkan nanti
```

Pilihan pertama hanya muncul bila database belum ada. Database hanya dibuat
setelah Anda memilihnya, dan yang sudah ada tidak pernah ditimpa. Namanya
boleh berisi huruf, angka, `_`, dan `-`.

Jenis `web` dan `api` menghapus file sesuai `install/presets.php`. Folder itu
dihapus setelah jenis dipilih, jadi menjalankan `install` lagi hanya mengatur
database.

### Nama database

Untuk MySQL dan PostgreSQL, nama yang ditawarkan diambil dari nama folder:
proyek `toko-saya` memakai `toko_saya`.

### Mode ketat

`declare(strict_types=1)` membuat PHP menolak jenis data yang tidak pas, misalnya
teks `"5"` untuk parameter `int`. Proyek baru tidak memakainya, kecuali dipilih
saat penyiapan pertama. Pilihannya tersimpan di `config/app.php` (`strict`), dan
`make:*` mengikutinya.

Tanpa mode ketat, `"12.5"` yang dikirim ke parameter `int` menjadi `12` dengan
peringatan saja. **Selalu validasi isian** (`integer`, `numeric`) sebelum dipakai.

## exora new

`exora/installer` membuat proyek dari mana saja, seperti `laravel new`:

```bash
composer global require exora/installer   # sekali saja
exora new toko-saya
```

Semua pertanyaan dijawab sebelum proyek diunduh; setelah itu `install` dijalankan
dengan jawaban tersebut. Kalau `exora` tidak dikenali, masukkan folder
`composer global config bin-dir --absolute` ke `PATH`.

## php exora doctor

Memeriksa versi dan ekstensi PHP, `.env`, `APP_KEY`, folder `storage/`, koneksi
database, migration yang belum jalan, dan `APP_DEBUG` di produksi. Kode keluar
1 bila ada masalah, jadi bisa dipakai di skrip deploy.

## php exora storage:link

Membuat `public/storage` menunjuk ke `storage/app/public` (di Windows memakai
junction, tidak perlu hak administrator). File di `storage/app/private`, seperti
foto profil, tidak ikut.

## php exora db:seed

Menjalankan `database/seeders/DatabaseSeeder.php`. Seeder bawaan membuat akun
`demo@example.com` dengan password acak, dan hanya bila `APP_ENV=local`.

## Menjalankan di web server

Arahkan *document root* ke folder `public/`, bukan folder proyek. Bila folder proyek yang dibuka, `.env` bisa diunduh siapa saja.

`php exora serve` hanya untuk pengembangan.

### Apache (Laragon, XAMPP, cPanel)

`public/.htaccess` sudah ada di proyek baru. Proyek yang dibuat sebelum 1.4.1 belum punya; tanpa file itu semua alamat selain `/` menjawab 404. Buat `public/.htaccess`:

```apache
# For Apache (Laragon, XAMPP, cPanel). The document root must be this folder.
<IfModule mod_rewrite.c>
    <IfModule mod_negotiation.c>
        Options -MultiViews -Indexes
    </IfModule>

    RewriteEngine On

    # Apache with CGI or FastCGI drops this header; API tokens need it.
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

    # Everything that is not a file goes to the application.
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
```

Apache harus memuat `mod_rewrite` dan mengizinkan `.htaccess` (`AllowOverride All`).

### Nginx

```nginx
server {
    listen 80;
    server_name toko.test;
    root /var/www/toko/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    # Only index.php runs; other PHP files and hidden files are not served.
    location ~ \.php$ { return 404; }
    location ~ /\.(?!well-known) { deny all; }
}
```

Di produksi isi juga `APP_ENV=production`, `APP_DEBUG=false`, dan `APP_URL` sesuai alamat situs.

### Di belakang Cloudflare atau load balancer

Semua pengunjung tampak beralamat sama, yaitu alamat proxy, sehingga batas percobaan login dipakai bersama. Sebutkan proxy yang dipercaya:

```ini
# Alamat atau rentang, dipisah koma
TRUSTED_PROXIES=10.0.0.0/8
```

Alamat pengunjung lalu dibaca dari `X-Forwarded-For`, dan header `X-Forwarded-*` dari pihak lain dibuang. `TRUSTED_PROXIES=*` mempercayai siapa pun yang tersambung; pakai hanya bila server memang tidak bisa dihubungi selain lewat proxy. Cloudflare menerbitkan daftar rentang alamatnya di https://www.cloudflare.com/ips/.

Proyek dari 1.4.1 atau sebelumnya: tambahkan `'trusted_proxies' => env('TRUSTED_PROXIES', ''),` di `config/app.php`.

### Log

Log ditulis per hari di `storage/logs`. `LOG_DAYS=14` menghapus yang lebih lama; `0` menyimpan semuanya. Proyek lama: tambahkan `'days' => (int) (env('LOG_DAYS') ?? 14),` di `config/logging.php`.
