<?php

declare(strict_types=1);

namespace Exora\Pdf;

use Exora\Core\Application;
use Exora\Core\Support\Locale;

/**
 * The words documents print. A line in the application's lang file wins;
 * without one, Indonesian and English come from here.
 */
final class Wording
{
    /** English => Indonesian. The English text is the key. */
    public const INDONESIAN = [
        'Page :page of :pages' => 'Halaman :page dari :pages',
        'Invoice' => 'Faktur',
        'Quotation' => 'Penawaran Harga',
        'Purchase Order' => 'Pesanan Pembelian',
        'Delivery Note' => 'Surat Jalan',
        'Credit Note' => 'Nota Kredit',
        'Receipt' => 'Kuitansi',
        'Sales Receipt' => 'Struk Belanja',
        'Cash Receipt Voucher' => 'Bukti Kas Masuk',
        'Cash Payment Voucher' => 'Bukti Kas Keluar',
        'Payment Reminder' => 'Pengingat Pembayaran',
        'Payslip' => 'Slip Gaji',
        'Payroll Summary' => 'Rekap Gaji',
        'Bonus Slip' => 'Slip Bonus / THR',
        'Number' => 'Nomor',
        'Date' => 'Tanggal',
        'Due date' => 'Jatuh tempo',
        'Valid until' => 'Berlaku sampai',
        'Delivery date' => 'Tanggal kirim',
        'Reference' => 'Referensi',
        'Period' => 'Periode',
        'Payment method' => 'Cara bayar',
        'To' => 'Kepada',
        'Supplier' => 'Pemasok',
        'Item' => 'Barang',
        'Qty' => 'Jml',
        'Unit' => 'Satuan',
        'Price' => 'Harga',
        'Amount' => 'Jumlah',
        'Account' => 'Akun',
        'Description' => 'Keterangan',
        'Total' => 'Total',
        'Subtotal' => 'Subtotal',
        'Amount in words' => 'Terbilang',
        'Notes' => 'Catatan',
        'Received from' => 'Sudah terima dari',
        'Paid to' => 'Dibayarkan kepada',
        'Payment for' => 'Untuk pembayaran',
        'Prepared by' => 'Dibuat oleh',
        'Checked by' => 'Diperiksa oleh',
        'Approved by' => 'Disetujui oleh',
        'Received by' => 'Diterima oleh',
        'Sender' => 'Pengirim',
        'Driver' => 'Sopir',
        'Receiver' => 'Penerima',
        'Regards' => 'Hormat kami',
        'Employee' => 'Karyawan',
        'Employer' => 'Perusahaan',
        'Name' => 'Nama',
        'ID' => 'NIK',
        'Position' => 'Jabatan',
        'Department' => 'Bagian',
        'Earnings' => 'Pendapatan',
        'Deductions' => 'Potongan',
        'Total earnings' => 'Total pendapatan',
        'Total deductions' => 'Total potongan',
        'Net pay' => 'Gaji bersih',
        'Total received' => 'Total diterima',
        'Our records show that the invoices below have not been paid. Please arrange payment soon. If you have already paid, please ignore this letter.' => 'Menurut catatan kami, tagihan di bawah ini belum dibayar. Mohon segera melakukan pembayaran. Bila sudah membayar, abaikan surat ini.',
        'Income Statement' => 'Laporan Laba Rugi',
        'Balance Sheet' => 'Neraca',
        'Cash Flow Statement' => 'Laporan Arus Kas',
        'General Ledger' => 'Buku Besar',
        'Sales Report' => 'Laporan Penjualan',
        'Stock Report' => 'Laporan Stok',
        'Report' => 'Laporan',
        'Revenue' => 'Pendapatan Usaha',
        'Cost of sales' => 'Harga Pokok Penjualan',
        'Gross profit' => 'Laba kotor',
        'Expenses' => 'Beban',
        'Income before tax' => 'Laba sebelum pajak',
        'Tax' => 'Pajak',
        'Net income' => 'Laba bersih',
        'Assets' => 'Aset',
        'Liabilities' => 'Kewajiban',
        'Equity' => 'Modal',
        'Total liabilities and equity' => 'Total kewajiban dan modal',
        'Operating activities' => 'Aktivitas operasi',
        'Investing activities' => 'Aktivitas investasi',
        'Financing activities' => 'Aktivitas pendanaan',
        'Net change in cash' => 'Kenaikan (penurunan) kas',
        'Opening balance' => 'Saldo awal',
        'Closing balance' => 'Saldo akhir',
        'Debit' => 'Debit',
        'Credit' => 'Kredit',
        'Balance' => 'Saldo',
        'Customer' => 'Pelanggan',
        'Code' => 'Kode',
        'Stock' => 'Stok',
        'Value' => 'Nilai',
        'Cashier' => 'Kasir',
        'Paid' => 'Bayar',
        'Change' => 'Kembali',
        'Thank you' => 'Terima kasih',
        'Parking Ticket' => 'Karcis Parkir',
        'Plate number' => 'Nomor polisi',
        'Vehicle' => 'Kendaraan',
        'Entered' => 'Masuk',
        'Keep this ticket. Show it when you leave.' => 'Simpan karcis ini. Tunjukkan saat keluar.',
        'Queue Number' => 'Nomor Antrean',
        'Service' => 'Layanan',
        'Waiting ahead' => 'Antrean di depan',
        'Please wait until your number is called.' => 'Mohon menunggu sampai nomor Anda dipanggil.',
        'Transfer Receipt' => 'Bukti Transfer',
        'From' => 'Dari',
        'Bank' => 'Bank',
        'Account number' => 'Nomor rekening',
        'Fee' => 'Biaya',
        'Status' => 'Status',
        'Certificate' => 'Sertifikat',
        'This certificate is given to' => 'Sertifikat ini diberikan kepada',
        'Subject' => 'Perihal',
        'Attachment' => 'Lampiran',
        'Dear' => 'Kepada Yth.',
        'Sincerely' => 'Hormat kami',
        'January' => 'Januari',
        'February' => 'Februari',
        'March' => 'Maret',
        'April' => 'April',
        'May' => 'Mei',
        'June' => 'Juni',
        'July' => 'Juli',
        'August' => 'Agustus',
        'September' => 'September',
        'October' => 'Oktober',
        'November' => 'November',
        'December' => 'Desember',
    ];

    public static function get(string $english): string
    {
        if (Application::getInstance() !== null) {
            $line = __($english);

            if ($line !== $english) {
                return $line;
            }
        }

        return Locale::choose(self::INDONESIAN[$english] ?? $english, $english);
    }
}
