# API

Endpoint contoh:

| Method | URI | Keterangan |
| --- | --- | --- |
| GET | `/` | Halaman home (HTML) |
| GET | `/about` | Halaman about (HTML) |
| GET | `/api/health` | Health check JSON |

Response JSON otomatis ketika controller atau closure mengembalikan array.
Error divalidasi mengembalikan HTTP 422 dengan `{ "message": "...", "errors": { ... } }`.
