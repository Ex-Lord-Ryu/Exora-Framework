# Database

Default proyek memakai SQLite (`storage/database.sqlite`), tanpa pengaturan apa pun.

## Pindah ke MySQL atau MariaDB

1. Pastikan server database jalan dan ekstensi PHP `pdo_mysql` aktif.
2. Buat database kosong:

   ```sql
   CREATE DATABASE exora CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

3. Di `.env`, ganti `DB_CONNECTION` lalu buka komentar baris di bawahnya:

   ```
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=exora
   DB_USERNAME=root
   DB_PASSWORD=
   ```

4. Buat tabelnya:

   ```
   php exora migrate
   ```

Data di SQLite tidak ikut pindah; `migrate` hanya membuat tabel.

`DB_CHARSET` bawaannya `utf8mb4`. Isi `DB_SOCKET` hanya jika server diakses lewat unix socket (Linux atau macOS).

Jika konfigurasi pernah di-cache dengan `php exora config:cache`, hapus `bootstrap/cache/config.php` setelah mengubah `.env`.

## Pindah ke PostgreSQL

Aktifkan ekstensi `pdo_pgsql`, buat database (`CREATE DATABASE exora;`), isi `.env`, lalu `php exora migrate`:

```
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=exora
DB_USERNAME=postgres
DB_PASSWORD=
```

`DB_SSLMODE=require` untuk server yang mewajibkan SSL.

## Perintah

```
php exora migrate
php exora migrate:status
php exora migrate:rollback
php exora make:migration create_products_table --create=products
```

Tabel `jobs` dan `failed_jobs` untuk antrian dibuat oleh migration `create_jobs_table` yang sudah tersedia.
