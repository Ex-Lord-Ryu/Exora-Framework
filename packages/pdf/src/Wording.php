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
