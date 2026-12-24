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

## Dokumentasi proyek

- Semua dokumentasi ada di `docs/`; pengecualian `README.md`, `AGENTS.md`, `CHANGELOG.md` di root.
- Nama file huruf kecil dengan tanda hubung; catatan keputusan bernomor empat digit di `docs/05-keputusan/`.
- `php exora docs:check` bisa dijalankan di CI.
- Panduan framework ini disertakan dalam paket sesuai versinya sehingga update tidak menimpa `docs/` milik aplikasi.

## Perintah sendiri

```bash
php exora make:command SendDigest                 # app:send-digest
php exora make:command SendDigest --command=digest:send
```

Semua kelas di `app/Console/Commands` otomatis terdaftar, dan isi
konstruktornya diambil dari container.
