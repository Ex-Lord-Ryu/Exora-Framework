# API

Endpoint contoh:

| Method | URI | Keterangan |
| --- | --- | --- |
| GET | `/` | Halaman home (HTML) |
| GET | `/about` | Halaman about (HTML) |
| GET | `/api/health` | Health check JSON |

Preset `auth` juga punya halaman berikut (daftar lengkap: `php exora route:list`):

| Alamat | Isi |
| --- | --- |
| `/login`, `/register`, `/forgot-password`, `/reset-password/{token}` | masuk dan daftar |
| `/two-factor` | kode verifikasi 2 langkah saat masuk |
| `/auth/{provider}` | login Google atau GitHub |
| `/dashboard`, `/profile` | halaman pengguna |
| `/account/security`, `/account/two-factor` | password, sesi, 2 langkah, hapus akun |
| `/admin/users` | kelola akun, khusus admin |

Response JSON otomatis ketika controller atau closure mengembalikan array.
Error divalidasi mengembalikan HTTP 422 dengan `{ "message": "...", "errors": { ... } }`.
