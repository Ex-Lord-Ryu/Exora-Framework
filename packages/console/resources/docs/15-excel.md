# Excel dan CSV

Bawaan Exora, tanpa pustaka tambahan. XLSX butuh ekstensi PHP `zip` (dan
`xmlreader` untuk membaca); CSV tidak.

## Export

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

## Membaca

```php
use Exora\Excel\Excel;

foreach (Excel::read($path) as $baris => $data) {
    // $data['nama'], $data['email']
}
```

Baris pertama menjadi nama kolom: `Nama Lengkap` menjadi `nama_lengkap`. Untuk
file tanpa judul, `Excel::read($path, headings: false)`. `$path` boleh diganti
file upload dari `$request->file('berkas')`.

## Impor

```php
$result = Excel::import(
    $request->file('berkas'),
    [
        'nama' => 'required|string|max:100',
        'email' => 'required|email|unique:customers,email',
    ],
    fn (array $row) => DB::table('customers')->insert([
        'name' => $row['nama'],
        'email' => $row['email'],
    ]),
);

if (!$result->successful()) {
    // $result->errors: [nomor baris => [pesan, ...]]
}
```

Semua atau tidak sama sekali: bila satu baris saja salah, perubahan database
dibatalkan. Hanya kolom yang ada di aturan yang diteruskan. Bawaannya paling
banyak 10.000 baris (`maxRows:`).

File yang rusak, terlalu besar, atau bukan spreadsheet melempar
`Exora\Excel\ExcelException`. Tangkap dan tampilkan pesan Anda sendiri.

Batasi siapa yang boleh mengimpor. Jangan mengimpor ke tabel `users` atau kolom
hak akses dari file yang diunggah sembarang orang.

## Yang perlu diketahui

- Teks selalu ditulis sebagai teks, sehingga isian pengguna seperti `=1+1` tidak
  dijalankan sebagai rumus. Di CSV nilai seperti itu diberi awalan `'`.
- Angka (`int`, `float`) menjadi angka. Kirim nomor telepon atau kode sebagai
  string supaya nol di depan tidak hilang.
- Tanggal ditulis sebagai teks `2026-12-23 08:00:00`.
- Export: satu sheet, tanpa rumus atau format lain selain judul kolom tebal.
- Membaca: hanya sheet pertama. Rumus dibaca sebagai hasil terakhirnya, dan
  tanggal menjadi teks `2026-12-23`.
- Format lama `.xls` dan `.ods` tidak didukung.
- Nomor telepon yang diketik sebagai angka di Excel sudah kehilangan nol depan
  sebelum sampai ke aplikasi; format kolomnya sebagai teks.

## File yang didesain: `Excel::make()`

```php
use Exora\Excel\Column;
use Exora\Excel\Excel;

return Excel::make()
    ->theme('clean')                         // clean, bold, compact
    ->sheet('Penjualan', $rows, [
        'date' => Column::date('Tanggal'),
        'code' => Column::text('Kode'),
        'qty' => Column::number('Jml'),
        'price' => Column::money('Harga', 'IDR'),
        'total' => Column::money('Total')->bold(),
    ])
    ->title('Laporan Penjualan', 'Desember 2026')
    ->freezeHeader()->autoFilter()
    ->totals(['qty' => 'sum', 'total' => 'sum'])
    ->highlight('qty', '<', 3)
    ->download('penjualan.xlsx');
```

Method sesudah `sheet()` berlaku untuk sheet terakhir; panggil `sheet()` lagi
untuk sheet berikutnya.

| Method | Fungsi |
| --- | --- |
| `title($judul, ...$baris)` | Judul di atas tabel |
| `freezeHeader()`, `autoFilter()` | Kepala tetap terlihat, tombol filter |
| `totals([...])` | `sum`, `average`, `count`, `min`, `max` |
| `highlight($kolom, $operator, $nilai, $warna)` | Warnai sel yang cocok |
| `dropdown($kolom, [...])`, `between($kolom, $min, $max)` | Batasi isian |
| `merge('A1:C1')`, `rowHeight($pt)` | Gabung sel, tinggi baris |
| `landscape()`, `paper('A4')`, `fitToWidth()` | Pengaturan cetak; kepala diulang tiap halaman |
| `download()`, `save()`, `output()` | Hasilnya |

Kolom: `text()`, `auto()`, `number()`, `money()`, `percent()` (0,11 = 11%),
`date()`, `dateTime()`, lalu `width()`, `align()`, `wrap()`, `bold()`,
`italic()`, `color()`, `background()`.

### Kelompok dan pecah sheet

```php
->sheet('Penjualan', $rows, $columns)
->totals(['total' => 'sum'])
->groupBy('branch')                        // judul dan subtotal tiap cabang
->splitSheets(fn ($row) => substr($row['date'], 0, 7))   // satu sheet tiap bulan
```

- Keduanya menerima nama data atau fungsi, dan boleh dipakai bersamaan.
- Urutan kelompok mengikuti urutan kemunculan; **urutkan data dulu** bila perlu.
- Baris kelompok bisa dilipat di Excel. Subtotal dan total memakai `SUBTOTAL`,
  jadi tidak terhitung dua kali dan mengikuti filter.
- Keduanya membaca semua baris ke memori. `splitSheets()` paling banyak 200 sheet.

### PivotTable

```php
->sheet('Data', $rows, $columns)
->pivot(rows: 'branch', columns: 'month', sum: 'total')
```

PivotTable asli Excel di sheet tersendiri: penerima file bisa menggeser,
memfilter, dan me-refresh-nya. Sumbernya sheet yang ditambahkan terakhir.

```php
->pivot(rows: ['branch', 'item'], sum: ['qty', 'total'], values: ['total' => 'average'], name: 'Ringkasan')
```

- `sum` menjumlahkan; `values` untuk `count`, `average`, `min`, `max`.
- Tiap kolom sumber perlu judul yang berbeda. Kolom bernilai rumus tidak bisa
  dipakai di `rows` atau `columns`.
- Tidak bisa digabung dengan `groupBy()` atau `splitSheets()` pada sheet yang sama.
- **Angkanya dihitung oleh Excel saat file dibuka.** File unduhan terbuka dalam
  *Protected View*, sehingga tabelnya kosong sampai penerima menekan
  *Enable Editing*; petunjuknya sudah ditulis di atas tabel. Pratinjau di ponsel
  atau email juga menampilkannya kosong.

**Rumus** hanya lewat `Excel::formula()`; `{row}` berarti nomor barisnya:

```php
$row['total'] = Excel::formula('=C{row}*D{row}');
```

Teks biasa yang diawali `=`, misalnya isian pengguna, tetap teks. Jangan
menyusun isi `formula()` dari input pengguna.

Hasil rumus dihitung oleh program spreadsheet saat file dibuka, jadi
`Excel::read()` membaca sel rumus sebagai kosong.

## Merapikan file yang dibuka: `Excel::open()`

Untuk file yang belum rapi, misalnya semua data menumpuk di kolom A
(`Kopi;Jan;10` per sel):

```php
$data = Excel::open($request->file('file'))
    ->splitColumn('A', into: ['product', 'month', 'quantity']);

$data->preview(10);   // 10 baris pertama
$data->problems();    // [37 => ['Ada 2 bagian, seharusnya 3: "Teh;Mar"']]

return $data->pivot(rows: 'product', columns: 'month', sum: 'quantity')
    ->download('ringkasan.xlsx');
```

| Method | Fungsi |
| --- | --- |
| `splitColumn($kolom, by:, into:)` | Pecah kolom; pemisah `;`, tab, `\|`, `,` dikenali sendiri |
| `unpivot(['Jan', 'Feb'], 'month', 'quantity')` | Kolom bulan menjadi baris |
| `fields(['name' => ['Nama', 'Full name']])` | Cocokkan judul kolom ke nama field |
| `preview()`, `rows()`, `count()`, `columns()` | Lihat hasilnya |
| `problems()`, `skipProblems()` | Baris bermasalah |
| `workbook()`, `pivot()` | File rapi, dengan atau tanpa PivotTable |
| `validate($rules)`, `import($rules, $save)` | Periksa, lalu simpan |

**Pembukaan:** `Excel::open($file, sheet: 'Data', skip: 2)` memilih sheet dan
melewati baris judul di atas tabel. `Excel::sheets($file)` memberi nama-namanya.

**Judul kolom** dikenali sendiri: baris pertama yang berisi angka atau tanggal
dianggap data. Pada kolom yang dipecah, baris pertama yang seluruhnya teks
dianggap judul bila sama dengan `into`, atau bila baris di bawahnya berisi
angka. Kalau tebakannya tidak pas, tentukan dengan `headings: true` / `false`.

**Angka dan tanggal** mengikuti locale aplikasi, atau `locale: 'id'`:

| Locale | Angka | Tanggal |
| --- | --- | --- |
| `id` | `1.500.000` atau `1500000,5` | `24/12/2026` |
| `en` | `1,500,000` atau `1500000.5` | `12/24/2026` |

Angka berawalan nol (`0812`, `007`) tetap teks.

**Baris bermasalah** (jumlah bagian salah, atau teks di kolom angka/tanggal)
tidak digeser atau dibuang diam-diam: `workbook()`, `pivot()`, dan `import()`
menolaknya sampai diperbaiki, atau sampai `skipProblems()` dipanggil.

### Impor bertahap

```php
$data = Excel::open($file)->fields(['name' => 'Nama', 'price' => ['Harga', 'Harga Jual']]);
$rules = ['name' => 'required', 'price' => 'required|numeric'];

$errors = $data->validate($rules);                       // tanpa menyimpan
$result = $data->import($rules, fn (array $rows) => Product::insert($rows), batch: 500);
```

Semua baris diperiksa dulu; bila ada yang gagal, tidak ada yang disimpan.
`batch: 500` mengirim 500 baris sekali jalan ke `$save`. Aturan `unique` tidak
melihat duplikat di dalam file itu sendiri; untuk itu pakai `Excel::import()`.
Data dibaca ke memori, paling banyak 100.000 baris (`maxRows:`).

