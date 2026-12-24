# Exora — Rencana 1.3.0: PDF dan Excel

24 Desember 2026 · status: **draf, menunggu persetujuan**

## Tujuan

Dua pustaka buatan sendiri, tanpa dependensi Composer:

- **PDF** untuk dokumen keuangan, data, dan struk, dengan banyak template siap pakai.
- **Excel** untuk impor dan ekspor yang bentuk hasilnya bisa dipilih, termasuk PivotTable asli.

Contoh kode di dokumen ini adalah rancangan cara pakai. Nama method masih bisa berubah saat dikerjakan.

## Aturan bahasa

- **Kode berbahasa Inggris:** nama class, method, variabel, tema, template, opsi, komentar, dan PHPDoc.
- **Teks di dokumen yang dihasilkan** (judul "Invoice", "Total", cap "PAID", nama bulan) mengikuti `app.locale`: `id` atau `en`, bisa diganti lewat file `lang/`.
- **Format angka dan tanggal** juga mengikuti locale, dan bisa ditentukan sendiri. Indonesia bukan satu-satunya pilihan.
- **Dokumentasi** bahasa Indonesia seperti dokumen Exora lain.

## Dua bahasa bawaan

Exora menyertakan bahasa Indonesia (`id`, bawaan) dan Inggris (`en`). Ini dikerjakan paling dulu, supaya PDF dan Excel langsung mengikutinya.

- Kunci terjemahan dan teks di kode berbahasa Inggris: `__('Profile saved.')`.
- Skeleton membawa `lang/id.php` dan `lang/en.php` yang lengkap. Tampilan bawaan tetap berbahasa Indonesia.
- Komentar di skeleton (controller, config, seeder, CSS, JS) diterjemahkan ke bahasa Inggris.
- Pengunjung bisa berganti bahasa lewat tombol di header dan topbar, di samping tombol tema. Pilihannya diingat; `APP_LOCALE` menjadi bawaannya. Halaman, pesan validasi, dan halaman error ikut berganti.
- Test memastikan setiap teks punya terjemahan di kedua bahasa.

Menambah bahasa lain cukup dengan menambah satu file di `lang/`.

### Perintah bahasa

| Perintah                                     | Hasil                                                                                          |
| -------------------------------------------- | ---------------------------------------------------------------------------------------------- |
| `php exora lang:add ja`                      | Membuat `lang/ja.php` berisi semua kalimat, siap diisi                                         |
| `php exora lang:check`                       | Melaporkan kalimat yang belum diterjemahkan atau tidak dipakai lagi                            |
| `php exora lang:translate ja --style=formal` | **Opsional, memakai AI** lewat AI SDK Exora (butuh API key): mengisi kalimat yang masih kosong |

- Kalimat yang belum diterjemahkan tampil dalam bahasa Inggris.
- `lang:translate` hanya dijalankan saat pengembangan. Hasilnya disimpan ke file untuk diperiksa; aplikasi yang berjalan tidak memanggil AI.
- Terjemahan yang sudah diisi tidak ditimpa, kecuali diminta. Placeholder seperti `:name` harus tetap utuh, dan diperiksa otomatis.
- Gaya bahasa lain bisa berupa file sendiri, misalnya `id_santai`.
- Tanggal, angka, mata uang, dan nama bulan untuk bahasa lain memakai ekstensi `intl` bila tersedia.

Proyek lama tidak terpengaruh: skeletonnya sudah menjadi salinan milik proyek itu, dan `__()` tetap bekerja seperti sebelumnya.

## Yang tidak boleh rusak

Kode yang ditulis untuk 1.2.0 harus tetap jalan tanpa diubah:

| Sudah ada                                              | Di 1.3.0                                                                              |
| ------------------------------------------------------ | ------------------------------------------------------------------------------------- |
| `Excel::save()`, `download()`, `read()`, `import()`    | Tetap. Fitur baru lewat `Excel::make()` (menulis) dan `Excel::open()` (mengolah file) |
| `Pdf::view()` dan `Pdf::html()` dengan `dompdf/dompdf` | Tetap, sebagai pilihan untuk yang ingin menulis HTML/CSS                              |
| —                                                      | `Pdf::make()`: pembuat PDF baru, tanpa Dompdf                                         |

## Gambar

Unggah foto besar, simpan hasil yang jauh lebih kecil dan terlihat sama di layar. Dipakai untuk foto profil dan logo di PDF.

```php
Image::from($request->file('avatar'))
    ->fit(512, 512)
    ->quality(85)
    ->store('avatars');
```

- **Di browser:** gambar diperkecil sebelum dikirim, sehingga upload cepat dan jarang terkena batas PHP. Tanpa JavaScript, batas server tetap berlaku.
- **Di server:** setiap gambar diproses ulang (kiriman browser tidak dipercaya). Data tersembunyi seperti lokasi GPS terbuang, dan arah foto dari kamera tetap benar.
- **Paket:** `packages/image`, namespace `Exora\Image`, butuh ekstensi `gd`. Tanpa `gd`, file disimpan seperti biasa dengan batas ukuran, dan `php exora doctor` memberi tahu.
- **Batas resolusi** tetap ada, supaya memori server tidak habis.
- **Hanya gambar.** File lain tidak diperkecil. File asli bisa dipilih untuk tetap disimpan, misalnya scan bukti transaksi.

## PDF

### Cara pakai

```php
return Pdf::make('A4')
    ->theme('clean')
    ->header($company)                          // logo, name, address
    ->title('Invoice')
    ->info(['Number' => 'INV-001', 'Date' => '2026-12-24'])
    ->table($items, [
        'name' => 'Item',
        'quantity' => Column::number('Qty'),
        'price' => Column::money('Price', 'IDR'),
    ])
    ->totals(['Subtotal' => $subtotal, 'Tax' => $tax, 'Total' => $total])
    ->signatures(['Prepared by', 'Received by'])
    ->download('invoice.pdf');
```

Template siap pakai dipanggil dengan datanya, dan tetap bisa diubah:

```php
return Pdf::template(new Payslip($data))->theme('bold')->download('payslip.pdf');
```

### Komponen

- Teks dan paragraf: ukuran, tebal, miring, warna, rata kiri/tengah/kanan.
- Tabel: kepala berulang tiap halaman, lebar kolom, subtotal per kelompok, warna selang-seling.
- Kop, kaki halaman, dan nomor halaman "Halaman 2 dari 5".
- Kolom berdampingan, garis, kotak, gambar (JPEG dan PNG).
- Ringkasan total, tempat tanda tangan, cap seperti "PAID" atau "DRAFT".
- QR dan barcode, dibuat sendiri.
- Format mata uang (termasuk rupiah), angka, tanggal, dan jumlah dalam huruf ("terbilang" untuk `id`, _amount in words_ untuk `en`).

### Desain

- **Tema:** warna, font, ukuran, jarak, gaya tabel. Bawaan: `clean`, `bold`, `compact`, dan bisa membuat sendiri.
- **Kertas:** A4, A5, F4, Letter, ukuran bebas, tegak atau melintang, serta struk 58 mm dan 80 mm yang tingginya mengikuti isi.
- **Template:** satu class per template. `php exora make:pdf TemplateName` menyalin kerangkanya ke `app/Pdf/`.
- **Font:** font bawaan PDF lebih dulu (cukup untuk Bahasa Indonesia dan Inggris), lalu TTF sendiri.

### Daftar template

| Kelompok         | Class template                                                                                        | Tahap |
| ---------------- | ----------------------------------------------------------------------------------------------------- | ----- |
| Penjualan        | `Invoice`, `Quotation`, `PurchaseOrder`, `DeliveryNote`, `CreditNote`                                 | 4     |
| Pembayaran       | `PaymentReceipt`, `CashReceiptVoucher`, `CashPaymentVoucher`, `PaymentReminder`                       | 4     |
| Penggajian       | `Payslip`, `PayrollSummary`, `BonusSlip` (THR/bonus)                                                  | 4     |
| Laporan keuangan | `IncomeStatement`, `BalanceSheet`, `CashFlowStatement`, `GeneralLedger`, `SalesReport`, `StockReport` | 5     |
| Struk 58/80 mm   | `SalesReceipt`, `ParkingTicket`, `QueueTicket`, `TransferReceipt`                                     | 5     |
| Umum             | `TableReport`, `Certificate`, `Letter`                                                                | 5     |

Template hanya menyusun dan menampilkan angka. Perhitungan pajak, gaji, dan saldo laporan keuangan dilakukan aplikasi.

## Excel

### Desain file

```php
return Excel::make()
    ->sheet('Sales', $rows, [
        'date' => Column::date('Date'),
        'total' => Column::money('Total', 'IDR'),
    ])
    ->theme('clean')
    ->freezeHeader()
    ->autoFilter()
    ->totals(['total' => 'sum'])
    ->download('sales.xlsx');
```

- Font, warna, border, rata teks, bungkus teks, lebar kolom, tinggi baris, gabung sel.
- Format angka, rupiah, persen, tanggal.
- Banyak sheet, judul di atas tabel, freeze, filter, pengaturan cetak.
- Daftar pilihan (dropdown), validasi, format bersyarat.
- Rumus hanya lewat `Excel::formula('=SUM(B2:B9)')`. Teks biasa yang diawali `=` tetap teks, seperti sekarang.

### Bentuk hasil

| Bentuk     | Hasil                                                     |
| ---------- | --------------------------------------------------------- |
| Tabel      | Baris dan kolom apa adanya                                |
| Kelompok   | Dikelompokkan dengan subtotal                             |
| PivotTable | PivotTable asli Excel, bisa digeser dan difilter penerima |
| Pecah      | Satu sheet untuk tiap cabang, bulan, dan sebagainya       |

```php
->pivot(rows: 'branch', columns: 'month', sum: 'total')
->splitSheets(by: 'year')
```

File PivotTable berisi sheet data sumber dan sheet PivotTable.

### Mengolah data yang menumpuk di kolom A

Tiap sel berisi satu baris data yang tergabung, misalnya `Coffee;Jan;10`.

```php
$data = Excel::open($file)
    ->splitColumn('A', by: ';', into: ['product', 'month', 'quantity']);

$data->preview(10);    // first 10 rows after splitting
$data->problems();     // e.g. row 37 has only 2 parts

return $data->pivot(rows: 'product', columns: 'month', sum: 'quantity')
    ->download('summary.xlsx');
```

- Pemisah dikenali otomatis (`;`, `,`, tab, `|`) atau ditentukan sendiri.
- Baris bermasalah dilaporkan, tidak digeser diam-diam.
- Angka dan tanggal dibaca sesuai locale: pada `id`, `1.500.000` berarti satu setengah juta; pada `en` ditulis `1,500,000`.
- Data melebar (kolom Jan, Feb, Mar) bisa diubah menjadi baris dengan `unpivot()` sebelum dipivot.

### Impor

- Pencocokan judul kolom ke nama field, termasuk judul alternatif.
- Lewati baris judul di atas tabel, pilih sheet.
- Pratinjau dan daftar kesalahan per baris sebelum disimpan.
- Simpan bertahap untuk file besar; tetap ada batas ukuran.

## Di luar rencana ini

- PDF: membaca atau mengedit PDF, tanda tangan digital, form isian, HTML/CSS tanpa Dompdf, aksara yang butuh pembentukan huruf (Arab, dan sejenisnya).
- Excel: menghitung rumus di PHP, grafik, gambar, makro, format `.xls`.

Grafik dan gambar di Excel bisa dipertimbangkan setelah rilis.

## Susunan paket

Kode di `packages/pdf` dan `packages/excel`, namespace `Exora\Pdf` dan `Exora\Excel`, tanpa dependensi Composer. Kelasnya hanya dimuat saat dipakai, jadi aplikasi yang tidak membuat dokumen tidak terbebani. Ekstensi yang dibutuhkan: `zlib` (PDF), `zip` dan `xmlreader` (XLSX).

Apakah keduanya kelak menjadi paket Composer terpisah diputuskan setelah rilis ini.

## Urutan kerja

Kerjakan berurutan; tiap tahap satu pull request dan baru lanjut setelah test lulus.

1. **Dua bahasa dan kode Inggris**, beserta `lang:add`, `lang:check`, dan `lang:translate` (lihat bagian di atas).
2. **Gambar:** perkecil dan proses ulang unggahan (lihat bagian di atas).
3. **Dasar PDF:** dokumen, halaman, teks, tabel, gambar, tema, kop dan nomor halaman.
4. **Template keuangan:** komponen total dan tanda tangan, rupiah dan terbilang; penjualan, pembayaran, penggajian; `make:pdf`.
5. **Laporan, struk, dan umum:** kertas struk, QR dan barcode, sisa template.
6. **Font TTF sendiri.**
7. **Desain Excel:** gaya, format, banyak sheet, filter, dropdown.
8. **Kelompok dan pecah sheet.**
9. **PivotTable asli.**
10. **Olah dan impor:** potong kolom, unpivot, pratinjau, impor bertahap.
11. **Rilis:** dokumentasi, contoh di skeleton, `CHANGELOG.md`, uji upgrade dari 1.2.0.

## Cara memastikan hasilnya benar

- Test otomatis untuk tiap komponen, di PHP 8.3 dan 8.4.
- XLSX dibuka dengan Microsoft Excel asli, termasuk refresh PivotTable, tanpa pesan perbaikan.
- PDF diperiksa di penampil Edge/Chrome dan Adobe Reader; struk dicoba di printer thermal bila tersedia.
- Contoh tiap template disimpan untuk diperiksa mata sebelum tahapnya digabung.

## Selesai jika

- [ ] Invoice, slip gaji, dan struk bisa dibuat tanpa memasang Dompdf.
- [ ] Dari file yang datanya menumpuk di kolom A, bisa didapat PivotTable dengan beberapa baris kode.
- [ ] Kode PDF dan Excel dari 1.2.0 jalan tanpa diubah.

## Perlu diputuskan sebelum mulai

1. **Rilis bertahap.** Alternatif: PDF dirilis lebih dulu (tahap 1–6), Excel menyusul (tahap 7–10).
2. **Daftar template** dan **tema bawaan:** ada yang ditambah atau dibuang?

Sudah diputuskan: nomor versi **1.3.0** (vibe coding bergeser ke versi sesudahnya), dan kode berbahasa Inggris.
