# AGENTS.md

Baca `docs/README.md` terlebih dahulu sebelum mengubah kode.

- Semua dokumentasi proyek ada di `docs/`. Pengecualian: `README.md`, `AGENTS.md`, dan `CHANGELOG.md` di root.
- Jalankan `php exora docs:check` sebelum commit.
- Ikuti konvensi di `docs/README.md`; perbarui dokumen yang sudah ada sebelum membuat file baru.
- Perubahan yang terlihat pengguna dicatat di `CHANGELOG.md` (Ditambah, Diubah, Diperbaiki, Dihapus).

Perintah umum:

```
php exora serve
php exora migrate
php exora make:model Product
php exora make:controller ProductController
php exora make:migration create_products_table
php exora make:job SendWelcomeEmailJob
php exora make:agent SupportAgent
php exora make:tool CheckOrderStatusTool
php exora queue:work
php exora schedule:run
php exora route:list
php exora docs:check
```
