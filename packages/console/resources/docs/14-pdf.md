# PDF

Ada dua cara. `Pdf::make()` menyusun dokumen lewat PHP dan tidak butuh pustaka
apa pun. `Pdf::view()` mengubah HTML menjadi PDF dengan Dompdf.

## Tanpa Dompdf: `Pdf::make()`

```php
use Exora\Pdf\Column;
use Exora\Pdf\Pdf;

return Pdf::make('A4')
    ->theme('clean')
    ->header(['name' => 'Toko Maju', 'address' => 'Jl. Melati 1', 'logo' => base_path('public/logo.png')])
    ->footer('Terima kasih.')
    ->title('Invoice')
    ->info(['Nomor' => 'INV-001', 'Tanggal' => '24-12-2026'])
    ->table($items, [
        'name' => 'Barang',
        'quantity' => Column::number('Jml'),
        'price' => Column::money('Harga', 'IDR'),
    ])
    ->download('invoice.pdf');
```

| Method | Fungsi |
| --- | --- |
| `title()`, `heading()`, `text()` | Teks; `text()` menerima `size`, `bold`, `italic`, `color`, `align` |
| `info([...])` | Pasangan label dan nilai |
| `table($rows, $columns)` | Kepala berulang tiap halaman; `$rows` boleh array atau model |
| `image($path, width:, height:)` | JPG, PNG, WebP, GIF (ukuran dalam mm) |
| `columns([fn ($c) => ..., ...], [2, 1])` | Isi berdampingan |
| `space()`, `line()`, `pageBreak()` | Jarak, garis, halaman baru |
| `header()`, `footer()`, `pageNumbers()` | Kop, kaki, dan nomor halaman |
| `theme()`, `style([...])` | `clean`, `bold`, `compact`, atau `Theme` sendiri |
| `download()`, `inline()`, `save()`, `output()` | Hasilnya |

Kertas: `A4`, `A5`, `F4`, `Letter`, atau `[lebar, tinggi]` dalam mm;
`->landscape()` untuk melintang. Margin dan jarak memakai mm, huruf memakai pt.

Kolom: `Column::text()`, `number()`, `money()`, `date()`, lalu `->width(30)` atau
`->width('40%')`, `->align('center')`, `->format(fn ($value, $row) => ...)`.

```php
->style(['accent' => '#1d4ed8', 'font' => 'times', 'headFill' => '#1d4ed8', 'headText' => '#ffffff'])
```

Batasan:

- Font: `helvetica`, `times`, `courier`. Hanya huruf Eropa Barat (cukup untuk
  Indonesia dan Inggris); huruf lain tampil sebagai `?`.
- `columns()` tidak boleh lebih tinggi dari satu halaman.
- PNG transparan, WebP, dan GIF butuh `gd`. Perkecil foto besar dulu dengan
  [`Image`](19-images.md).
- Jangan berikan path gambar dari input pengguna apa adanya.

## Dari HTML: Dompdf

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

### Pilihan lain

| Method | Hasil |
|---|---|
| `Pdf::html($html)` | PDF dari string HTML |
| `->paper('letter', 'landscape')` | ukuran dan arah kertas (bawaan A4 tegak) |
| `->inline('a.pdf')` | tampil di browser, tidak langsung diunduh |
| `->save($path)` | simpan ke file |
| `->output()` | isi PDF sebagai string |

### Batasan

- Dompdf mendukung sebagian CSS saja: pakai tabel, bukan flex atau grid.
- Tidak ada yang diambil dari internet. Gambar harus berupa `data:` URI atau file
  di dalam `public/`.
- PHP dan JavaScript di dalam dokumen tidak dijalankan.
- Laporan sangat panjang memakan banyak memori; buat lewat antrean.
