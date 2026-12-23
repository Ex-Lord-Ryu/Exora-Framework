# Export Excel dan CSV

Bawaan Exora, tanpa pustaka tambahan. XLSX butuh ekstensi PHP `zip`; CSV tidak.

Di `routes/auth.php`, di dalam grup `auth`:

```php
use Exora\Database\DB;
use Exora\Excel\Excel;

Route::get('/reports/users.xlsx', fn () => Excel::download(
    'pengguna.xlsx',
    DB::table('users')->select('name', 'email', 'created_at')->orderBy('name')->get(),
    ['Nama', 'Email', 'Terdaftar'],
));
```

Sebutkan kolomnya dengan `select()`: tanpa itu hash password ikut terekspor.
Siapa pun yang sudah masuk bisa membuka route ini; batasi dengan Gate bila perlu.

Ganti nama file menjadi `.csv` untuk CSV. `Excel::save($path, $rows, $headings)`
menulis ke file, misalnya dari job antrean.

## Yang perlu diketahui

- Teks selalu ditulis sebagai teks, sehingga isian pengguna seperti `=1+1` tidak
  dijalankan sebagai rumus. Di CSV nilai seperti itu diberi awalan `'`.
- Angka (`int`, `float`) menjadi angka. Kirim nomor telepon atau kode sebagai
  string supaya nol di depan tidak hilang.
- Tanggal ditulis sebagai teks `2026-12-23 08:00:00`.
- Satu sheet, tanpa rumus atau format lain selain judul kolom tebal.
- Hanya export. Membaca atau mengimpor file Excel belum didukung.
