# Instalasi dan pemeriksaan

## php exora install

```bash
php exora install                              # bertanya bila di terminal
php exora install --preset=api --db=pgsql      # tanpa bertanya
```

| Opsi | Nilai | Bawaan |
| --- | --- | --- |
| `--preset` | `auth`, `web`, `api` | `auth` |
| `--db` | `sqlite`, `mysql`, `pgsql` | `DB_CONNECTION` di `.env` |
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
