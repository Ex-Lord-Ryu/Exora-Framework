# Bahasa

Kode memakai bahasa Inggris; terjemahan ada di `lang/{kode}.php`.

```php
__('Profile saved.');
__('Hello :name', ['name' => $user->name]);
```

Baris yang belum ada atau kosong tampil sebagai teks Inggrisnya.

## Memilih bahasa

```env
APP_LOCALE=id          # bahasa awal
APP_LOCALES=id,en      # yang bisa dipilih pengunjung
```

Pilihan pengunjung disimpan di cookie `exora_locale` dan hanya dipakai bila
kodenya ada di `app.locales`. Tanpa `app.locales`, bahasa selalu `app.locale`.

## Menambah bahasa

```bash
php exora lang:add ja      # lang/ja.php berisi semua kalimat
php exora lang:check       # yang belum diterjemahkan (-) dan tidak dipakai (~)
```

Lalu tambahkan `ja` ke `APP_LOCALES`. Untuk bahasa selain `id` dan `en`,
`lang/ja.php` juga memuat pesan validasi.

Pemindai hanya menemukan teks yang ditulis langsung di dalam `__()`, di folder
`app`, `bootstrap`, `database`, `resources`, dan `routes`.

## Diterjemahkan AI (opsional)

```bash
php exora lang:translate ja --style=formal
```

Butuh `AI_PROVIDER` dan API key (lihat [AI SDK](09-ai.md)). Hanya baris kosong
yang diisi, dan hasil yang mengubah placeholder seperti `:name` ditolak.
**Periksa hasilnya sebelum dipakai.** Aplikasi yang berjalan tidak memanggil AI.
