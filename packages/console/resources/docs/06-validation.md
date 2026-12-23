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
- Gagal: JSON `422 { message, errors }`, atau untuk web redirect kembali dengan error + old input (`session()->getErrors()`, `old('name')`).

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

Bahasa pesan bawaan: `en` dan `id` (`app.locale`).
