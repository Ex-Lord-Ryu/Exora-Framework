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

## down dan up

```bash
php exora down                       # halaman perbaikan (503)
php exora down --secret=masuk-admin --retry=300
php exora up
```

`down` menampilkan alamat rahasia. Membukanya membuat browser itu bisa memakai
aplikasi seperti biasa selama 12 jam; yang lain tetap melihat halaman
`resources/views/errors/503.exo.php`. Keadaannya disimpan di `storage/down.json`.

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
