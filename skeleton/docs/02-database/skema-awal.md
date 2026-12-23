# Database

Default proyek memakai SQLite (`storage/database.sqlite`). Untuk MySQL, ubah `DB_CONNECTION=mysql` dan isi `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` di `.env`.

## Perintah

```
php exora migrate
php exora migrate:status
php exora migrate:rollback
php exora make:migration create_products_table --create=products
```

Tabel `jobs` dan `failed_jobs` dibuat otomatis oleh `QueueServiceProvider` saat driver queue database dipakai.
