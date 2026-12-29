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

## Notifikasi

Satu kabar, dikirim lewat email, disimpan di database, atau dikirim ke webhook.

```bash
php exora make:notification OrderShipped
php exora notification:table && php exora migrate   # hanya untuk channel database
```

```php
class OrderShipped extends Notification implements ShouldQueue
{
    public function __construct(public string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];          // dan/atau 'webhook'
    }

    public function toMail(object $notifiable): Message
    {
        return Message::to()->subject("Pesanan {$this->code}")->text('Sedang dikirim.');
    }

    public function toDatabase(object $notifiable): array
    {
        return ['code' => $this->code];
    }
}

notify($user, new OrderShipped('A-1'));       // atau Notify::send($users, ...)
```

- Email dikirim ke `routeNotificationForMail()` atau kolom `email` penerima.
- Webhook (ruang obrolan, sistem lain) memakai `toWebhook()` dan `webhookUrl()`.
- `ShouldQueue` mengirim lewat antrean (`queue:work`), satu job per channel.
  Properti notifikasi harus nilai biasa.
- Kalau satu channel gagal, yang lain tetap dikirim, lalu error-nya dilempar.

Membaca yang tersimpan, selalu untuk satu penerima:

```php
$store = new DatabaseNotifications();
$store->for($user);               // terbaru dulu
$store->unreadCount($user);
$store->markAsRead($user, $id);   // tanpa $id: semua
```

Di test: `Notify::fake()`, lalu `Notify::sent(OrderShipped::class)`.

## Disk S3

Berkas bisa disimpan di bucket Amazon S3 atau layanan yang memakai API yang
sama (Cloudflare R2, DigitalOcean Spaces, MinIO, dan lainnya), tanpa paket
tambahan.

```
FILESYSTEM_DISK=s3
S3_KEY=...
S3_SECRET=...
S3_BUCKET=toko
S3_REGION=ap-southeast-1
S3_ENDPOINT=                # kosong untuk Amazon; alamat layanan untuk yang lain
```

`storage()` dan `storage('s3')` dipakai sama seperti disk lokal (`put`,
`putFile`, `get`, `exists`, `delete`, `size`, `mimeType`). Untuk berkas privat,
buat tautan berbatas waktu:

```php
$tautan = storage('s3')->temporaryUrl('invoice/2026-001.pdf', 600);   // 10 menit
```

- Bucket sebaiknya **privat**. Isi `S3_URL` hanya kalau bucket-nya memang boleh
  dibaca siapa saja; `url()` memakainya.
- `S3_PREFIX` menaruh semua berkas di satu folder, misalnya per aplikasi.
- Berkas dipegang di memori saat dikirim atau diambil; untuk berkas ratusan MB,
  naikkan `memory_limit` atau pakai unggah langsung.
- Berkas yang sudah ada di disk lokal (misalnya foto profil) **tidak dipindahkan
  otomatis** saat `FILESYSTEM_DISK` diganti.
- Alamat bawaan memakai nama bucket di path bila `S3_ENDPOINT` diisi; atur
  `S3_PATH_STYLE=false` bila layanannya meminta sebaliknya. Nama bucket Amazon
  yang mengandung titik butuh `S3_PATH_STYLE=true`.

**Proyek yang dibuat sebelum 1.4:** tambahkan disk `s3` dari skeleton 1.4 ke
`config/filesystems.php`. Kode yang menulis tipe `LocalDisk` untuk hasil
`storage()` sebaiknya diganti `Exora\Storage\Disk`.

## Lampiran, CC, dan BCC

```php
Message::to('a@example.com')
    ->cc('b@example.com')
    ->bcc('c@example.com')
    ->subject('Invoice')
    ->text('Terlampir.')
    ->attach(storage_path('invoices/1.pdf'))
    ->attachData($csv, 'data.csv', 'text/csv');
```
