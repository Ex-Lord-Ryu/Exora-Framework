# Validation

```php
$data = $request->validate([
    'name' => 'required|string|min:3|max:100',
    'email' => 'required|email|unique:users,email',
    'password' => 'required|string|min:8|confirmed',
    'role' => 'in:user,admin',
    'items.*.qty' => 'required|integer|min:1',
]);
```

- Sukses: mengembalikan hanya field yang punya rule.
- Gagal: JSON `422 { message, errors }`, atau untuk web redirect kembali dengan error + old input (`session()->getErrors()`, `old('name')`). Pada `ValidationException`, `errors()` sama dengan `getErrors()`.

## Rule bawaan

`required`, `required_if`, `required_unless`, `required_with`, `required_without`, `filled`, `present`, `nullable`, `sometimes`, `string`, `numeric`, `integer`, `boolean`, `array`, `email`, `url`, `ip`, `json`, `date`, `date_format`, `regex`, `alpha`, `alpha_num`, `alpha_dash`, `digits`, `digits_between`, `min`, `max`, `between`, `size`, `in`, `not_in`, `same`, `different`, `confirmed`, `current_password` (password pengguna yang sedang login, opsional `current_password:session`), `gt`, `gte`, `lt`, `lte`, `unique:table,column,ignoreId,idColumn`, `exists:table,column`, `distinct`, `file`, `image`, `mimes:jpg,png`, `uploaded`, `accepted`.

`image` dan `mimes` memeriksa ekstensi dan isi file. `image` menerima jpg, png, gif, webp, bmp (bukan svg). `mimes` hanya mengenali: jpg, jpeg, png, gif, webp, bmp, svg, pdf, txt, csv, json, xml, zip, doc, docx, xls, xlsx, ppt, pptx, mp3, mp4.

## Pesan dan custom rule

```php
$request->validate($rules, ['email.required' => 'Email wajib diisi.'], ['email' => 'alamat email']);

class CustomRule implements \Exora\Validation\Rule { ... }
$validator = validator($data, ['code' => [new CustomRule()]]);

validator($data, ['code' => 'uppercase'])->extend('uppercase', fn ($attr, $value) => strtoupper($value) === $value);
```

Untuk file, angka pada `min`, `max`, `between`, dan `size` dalam **byte**, bukan
kilobyte: `file|max:2097152` berarti 2 MB.

Bahasa pesan bawaan: `en` dan `id` (`app.locale`).

## Form request

Aturan satu form bisa dipindah ke kelasnya sendiri:

```bash
php exora make:request StorePost     # app/Http/Requests/StorePostRequest.php
```

```php
public function store(StorePostRequest $request)
{
    Post::create($request->validated());   // hanya field yang punya aturan
}
```

Pemeriksaan terjadi sebelum controller berjalan. Kalau `authorize()` menjawab
`false`, hasilnya 403. Kalau isian salah, pengguna kembali ke form dengan pesan
error (atau 422 untuk JSON). `$request->route('id')` membaca bagian dari alamat.

## Aturan lain

| Aturan | Arti |
| --- | --- |
| `after:tanggal`, `before`, `after_or_equal`, `before_or_equal`, `date_equals` | dibandingkan dengan tanggal atau nama field lain |
| `uuid`, `lowercase`, `timezone` | bentuk teks |
| `starts_with:a,b`, `ends_with:a,b` | awalan dan akhiran |
| `decimal:2` atau `decimal:1,3` | jumlah angka di belakang koma |
| `enum:App\Enums\Status` | nilai backed enum |
| `prohibited` | harus kosong |
| `url` | hanya `http` dan `https`; `url:ftp,https` untuk skema lain |
| `uncommon_password` | menolak password yang paling sering ditebak |
| `regex:/pola/` | pola boleh berisi koma |
| `bail` | berhenti pada kesalahan pertama field itu |
| `mimetypes:application/pdf`, `dimensions:min_width=200,max_height=2000` | berkas upload |
