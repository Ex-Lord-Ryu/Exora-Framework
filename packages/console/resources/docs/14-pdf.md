# Export PDF

PDF bersifat opsional. Pasang pustakanya sekali di proyek Anda:

```
composer require dompdf/dompdf
```

Buat view biasa, misalnya `resources/views/reports/users.exo.php`:

```html
<!doctype html>
<meta charset="utf-8">
<style>table { width: 100%; border-collapse: collapse; } td, th { border: 1px solid #999; padding: 4px; }</style>
<h1>Daftar pengguna</h1>
<table>
    <tr><th>Nama</th><th>Email</th></tr>
    @foreach($users as $user)
        <tr><td>{{ $user['name'] }}</td><td>{{ $user['email'] }}</td></tr>
    @endforeach
</table>
```

Lalu di `routes/auth.php`, di dalam grup `auth`:

```php
use Exora\Database\DB;
use Exora\Pdf\Pdf;

Route::get('/reports/users.pdf', fn () => Pdf::view('reports.users', [
    'users' => DB::table('users')->orderBy('name')->get(),
])->landscape()->download('pengguna.pdf'));
```

Siapa pun yang sudah masuk bisa membuka route ini. Bila hanya admin yang boleh
melihat daftar pengguna, batasi dulu dengan Gate.

## Pilihan lain

| Method | Hasil |
|---|---|
| `Pdf::html($html)` | PDF dari string HTML |
| `->paper('letter', 'landscape')` | ukuran dan arah kertas (bawaan A4 tegak) |
| `->inline('a.pdf')` | tampil di browser, tidak langsung diunduh |
| `->save($path)` | simpan ke file |
| `->output()` | isi PDF sebagai string |

## Batasan

- Dompdf mendukung sebagian CSS saja: pakai tabel, bukan flex atau grid.
- Tidak ada yang diambil dari internet. Gambar harus berupa `data:` URI atau file
  di dalam `public/`.
- PHP dan JavaScript di dalam dokumen tidak dijalankan.
- Laporan sangat panjang memakan banyak memori; buat lewat antrean.
