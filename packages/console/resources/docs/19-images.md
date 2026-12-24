# Gambar

Memperkecil dan menyimpan ulang gambar unggahan. Butuh ekstensi `gd`.

```php
use Exora\Image\Image;

$path = Image::from($request->file('avatar'))
    ->cover(512, 512)     // penuhi kotak, potong bagian tepi
    ->format('jpg')
    ->quality(85)
    ->store('avatars');   // disk "local" (privat)
```

| Method | Fungsi |
| --- | --- |
| `fit($w, $h)` | Perkecil agar muat, proporsi tetap |
| `cover($w, $h)` | Isi kotak tepat, potong dari tengah |
| `format('jpg'\|'png'\|'webp')` | Ubah jenis file; bawaan mengikuti aslinya |
| `quality(1-100)` | Mutu JPG dan WebP, bawaan 85 |
| `keepOriginal()` | Simpan juga file asli di folder `original/` |
| `maxPixels($n)` | Batas resolusi, bawaan 50 juta piksel |
| `contents()` | Hasilnya sebagai string, tanpa disimpan |

- Gambar tidak pernah diperbesar. Arah foto dari kamera dibetulkan.
- Data tersembunyi (lokasi GPS, merek kamera) terbuang. **File asli dari
  `keepOriginal()` masih memuatnya**, jadi jangan disajikan ke publik.
- GIF disimpan sebagai PNG; animasinya hilang.
- File yang bukan JPG, PNG, GIF, atau WebP, atau terlalu besar untuk memori,
  melempar `ImageException`.
- Tanpa `gd`, `store()` menyimpan file apa adanya. Cek `Image::available()`
  dan sesuaikan batas unggahan.

## Di browser

Di skeleton, beri `'resize' => 1024` pada komponen `field` bertipe file. Gambar
diperkecil sebelum dikirim. Server tetap memproses ulang kirimannya.
