# File dan Email

## Menyimpan file

```php
storage()->put('reports/mei.txt', $isi);   // disk "local": storage/app/private
storage()->get('reports/mei.txt');         // null bila tidak ada
storage()->delete('reports/mei.txt');

$path = storage('public')->putFile('avatars', $request->file('photo'));
storage('public')->url($path);             // /storage/avatars/...
```

- `putFile()` memberi nama acak; ekstensinya ditentukan dari isi file, bukan dari nama kiriman. Validasi dulu dengan rule `image` atau `mimes`.
- Path tidak bisa keluar dari folder disk (`..`, path absolut, dan sejenisnya ditolak).
- Disk `local` tidak punya URL. Sajikan lewat controller yang memeriksa hak akses.
- URL disk `public` baru bisa dibuka bila `public/storage` mengarah ke `storage/app/public`.
- Disk diatur di `config/filesystems.php`.

## Mengirim email

```php
use Exora\Mail\Message;

mailer()->send(
    Message::to($user->email)
        ->subject('Selamat datang')
        ->text("Halo {$user->name}")
        ->html('<p>Halo ' . e($user->name) . '</p>'),
);
```

- `MAIL_DRIVER=log` (bawaan) menulis email ke `storage/logs` pada level `info`, tidak mengirim. Jangan dipakai di produksi: log akan berisi tautan seperti reset password.
- `MAIL_DRIVER=smtp` mengirim lewat `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`.
- `MAIL_ENCRYPTION`: `tls` (STARTTLS, port 587), `ssl` (port 465), atau `none`. Sertifikat selalu diperiksa. Untuk Mailpit lokal: port 1025, `none`.
- Alamat, nama, dan subjek yang mengandung baris baru ditolak dengan `MailException`.
- Pengiriman berjalan saat request. Untuk halaman yang harus cepat, kirim dari job antrian.
