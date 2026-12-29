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

## Tabel bawaan (preset auth)

| Tabel | Kolom penting | Untuk |
| --- | --- | --- |
| `users` | `name`, `email`, `password`, `role`, `avatar`, `email_verified_at`, `api_token` | akun |
| `role_permissions` | `role`, `permission` | izin per peran |
| `remember_tokens` | `user_id`, `token_hash`, `expires_at` | "ingat saya" |
| `password_reset_tokens`, `email_verification_tokens` | `email`, `token_hash`, `expires_at` | tautan lewat email |
| `two_factor_secrets` | `user_id`, `secret`, `codes`, `confirmed_at` | verifikasi 2 langkah |
| `social_accounts` | `user_id`, `provider`, `provider_id` | login Google, GitHub |
| `activities` | `user_id`, `action`, `device`, `ip` | riwayat aktivitas akun |
| `jobs`, `failed_jobs` | `queue`, `payload`, `attempts` | antrean |

Preset `web` dan `api` hanya memakai `jobs` dan `failed_jobs`. Tambahkan tabel
proyek Anda di bawah ini.
