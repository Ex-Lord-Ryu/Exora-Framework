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

### Font sendiri

Font bawaan `helvetica`, `times`, `courier` hanya punya huruf Eropa Barat (cukup
untuk Indonesia dan Inggris); huruf lain tampil sebagai `?`. Untuk font lain,
daftarkan file `.ttf`, misalnya di service provider:

```php
Pdf::font('brand', base_path('resources/fonts/Brand-Regular.ttf'),
    bold: base_path('resources/fonts/Brand-Bold.ttf'));

return Pdf::template(new Invoice($data))->font('brand')->download('invoice.pdf');
```

- Hanya huruf yang dipakai yang ditanam, jadi filenya tetap kecil, dan teksnya
  bisa disalin serta dicari.
- Gaya yang tidak didaftarkan digambar dengan font biasa.
- Huruf yang tidak ada di font tampil sebagai kotak kosong.
- Hanya TrueType (`.ttf`), bukan `.otf` atau `.ttc`. Aksara yang hurufnya perlu
  dirangkai atau ditulis dari kanan (Arab, Hindi, dan sejenisnya) belum didukung.
- Pastikan lisensi font mengizinkan penanaman di PDF.

Batasan:

- `columns()` tidak boleh lebih tinggi dari satu halaman.
- PNG transparan, WebP, dan GIF butuh `gd`. Perkecil foto besar dulu dengan
  [`Image`](19-images.md).
- Jangan berikan path gambar dari input pengguna apa adanya.

## Template siap pakai

```php
use Exora\Pdf\Pdf;
use Exora\Pdf\Templates\Invoice;

return Pdf::template(new Invoice([
    'company' => ['name' => 'Toko Maju', 'address' => 'Jl. Melati 1'],
    'number' => 'INV-001',
    'date' => '2026-12-24',
    'party' => ['name' => 'PT Sumber', 'address' => 'Jakarta'],
    'items' => [['name' => 'Kopi', 'quantity' => 2, 'price' => 65000]],
    'signer' => 'Sari',
]))->download('invoice.pdf');
```

| Template | Data selain `company` |
| --- | --- |
| `Invoice`, `Quotation`, `CreditNote` | `number`, `date`, `party`, `items`; `due_date`, `valid_until`, `reference` |
| `PurchaseOrder`, `DeliveryNote` | sama; `delivery_date`, `reference` |
| `PaymentReceipt` | `number`, `date`, `received_from`, `amount`, `description`, `method` |
| `CashReceiptVoucher`, `CashPaymentVoucher` | `number`, `date`, `party`, `lines` |
| `PaymentReminder` | `date`, `party`, `invoices`, `message` |
| `Payslip`, `BonusSlip` | `period`, `employee`, `earnings`, `deductions`, `net` |
| `PayrollSummary` | `period`, `employees` |

| `IncomeStatement`, `BalanceSheet`, `CashFlowStatement` | `period` dan bagian-bagiannya (`revenue`, `assets`, `operating`, ...) |
| `GeneralLedger` | `account`, `period`, `opening_balance`, `entries` |
| `TableReport`, `SalesReport`, `StockReport` | `rows`, `columns`, `period`, `group_by`, `sum` |
| `SalesReceipt`, `ParkingTicket`, `QueueTicket`, `TransferReceipt` | struk; `paper` => `58mm` untuk kertas kecil |
| `Certificate`, `Letter` | `name`, `description` / `recipient`, `body` |

Semua juga menerima `title`, `labels` (ganti kata, `['Item' => 'Produk']`),
`notes`, `signatures`, `stamp` (mis. `LUNAS`), `signer`, dan `currency`.
Rincian bentuk datanya ada di komentar tiap class.

- Template hanya menampilkan. **Pajak, diskon, dan potongan dihitung aplikasi**
  (`totals`, `deductions`, `net`). Tanpa itu, template hanya menjumlahkan baris.
- Terbilang muncul untuk bahasa `id` dan `en`.
- Judul dan label mengikuti bahasa aplikasi; bahasa lain lewat `lang:add`.

Buat sendiri dengan `php exora make:pdf MonthlyStatement` (ke `app/Pdf/`), atau
turunkan template yang ada.

Komponen tambahan untuk `Pdf::make()`: `totals([...])`, `signatures([...])`,
`stamp('LUNAS')`, `group()`, dan `table(..., groupBy: 'kategori', sum: ['jumlah'])`.
`Words::amount(1500000)` mengeja angka.

### Struk, QR, dan barcode

```php
Pdf::make('58mm')                       // atau '80mm'; tinggi mengikuti isi
    ->text('Toko Maju', bold: true, align: 'center')
    ->line(dashed: true)
    ->row('Kopi', 'Rp 65.000')
    ->row('Total', 'Rp 65.000', bold: true)
    ->qr('https://toko.test/s/91', 28, 'center')   // ukuran dalam mm
    ->barcode('TRX-0091', 10, align: 'center');    // Code 128, ASCII
```

Cetak struk dengan skala 100% ("ukuran asli"), bukan "sesuaikan halaman".
`frame()` memberi bingkai halaman, `qr()` dan `barcode()` juga bisa dipakai di
kertas biasa.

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
