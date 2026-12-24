<?php

declare(strict_types=1);

namespace Exora\Tests\Pdf;

use Exora\Pdf\Column;
use Exora\Pdf\Pdf;
use Exora\Pdf\PdfException;
use Exora\Pdf\Template;
use Exora\Pdf\Templates;
use Exora\Pdf\Words;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TemplateTest extends TestCase
{
    public function test_amounts_are_spelled_in_both_languages(): void
    {
        $this->assertSame('Seribu seratus sebelas rupiah', Words::amount(1111, 'IDR', 'id'));
        $this->assertSame('Dua juta lima ratus ribu dua puluh satu rupiah', Words::amount(2500021, 'IDR', 'id'));
        $this->assertSame('Satu miliar satu rupiah', Words::amount('1000000001', 'IDR', 'id'));
        $this->assertSame('Nol rupiah', Words::amount(0, 'IDR', 'id'));
        $this->assertSame('Minus sepuluh dolar Amerika lima puluh sen', Words::amount(-10.5, 'USD', 'id'));
        $this->assertSame('One US dollar and one cent', Words::amount(1.01, 'USD', 'en'));
        $this->assertSame('One hundred twenty-one thousand fifteen rupiah', Words::amount(121015, 'IDR', 'en'));
    }

    /**
     * @return array<string, array{class-string<Template>, array<string, mixed>, list<string>}>
     */
    public static function templates(): array
    {
        $sale = [
            'number' => 'S-01', 'date' => '2026-12-24', 'party' => ['name' => 'PT Sumber', 'address' => 'Jl. Kenanga'],
            'items' => [['name' => 'Kopi', 'quantity' => 2, 'price' => 15000, 'unit' => 'pak']], 'signer' => 'Sari',
        ];
        $voucher = ['number' => 'K-01', 'date' => '2026-12-24', 'party' => 'Budi', 'lines' => [
            ['account' => '1101', 'description' => 'Bensin', 'amount' => 20000],
            ['account' => '1102', 'description' => 'Parkir', 'amount' => 5000],
        ]];
        $pay = [
            'period' => 'Desember 2026', 'employee' => ['name' => 'Budi', 'id' => 'K-7'], 'signer' => 'Sari',
            'earnings' => ['Gaji pokok' => 5000000, 'Makan' => 500000], 'deductions' => ['BPJS' => 100000],
        ];
        $money = static fn (int $value): string => "Rp\xA0" . number_format($value, 0, ',', '.');

        return [
            'invoice' => [Templates\Invoice::class, $sale + ['due_date' => '2027-01-07'], ['Faktur', 'PT Sumber', '7 Januari 2027', $money(30000), 'Sari']],
            'quotation' => [Templates\Quotation::class, $sale, ['Penawaran Harga', 'Kopi']],
            'purchase order' => [Templates\PurchaseOrder::class, $sale, ['Pesanan Pembelian', 'Pemasok']],
            'delivery note' => [Templates\DeliveryNote::class, $sale, ['Surat Jalan', 'Sopir', 'pak']],
            'credit note' => [Templates\CreditNote::class, $sale + ['reference' => 'INV-9'], ['Nota Kredit', 'INV-9']],
            'receipt' => [Templates\PaymentReceipt::class, ['number' => 'R-1', 'date' => '2026-12-24', 'received_from' => 'Budi', 'amount' => 75000], ['Kuitansi', 'Tujuh puluh lima ribu rupiah', $money(75000)]],
            'cash in' => [Templates\CashReceiptVoucher::class, $voucher, ['Bukti Kas Masuk', 'Sudah terima dari', '1102', $money(25000)]],
            'cash out' => [Templates\CashPaymentVoucher::class, $voucher, ['Bukti Kas Keluar', 'Dibayarkan kepada']],
            'reminder' => [Templates\PaymentReminder::class, ['date' => '2026-12-24', 'party' => 'Budi', 'invoices' => [['number' => 'INV-1', 'date' => '2026-11-01', 'due_date' => '2026-12-01', 'amount' => 90000]]], ['Pengingat Pembayaran', 'INV-1', '1 Desember 2026', $money(90000)]],
            'payslip' => [Templates\Payslip::class, $pay, ['Slip Gaji', 'Gaji pokok', 'BPJS', 'Gaji bersih', $money(5400000)]],
            'bonus' => [Templates\BonusSlip::class, ['deductions' => []] + $pay, ['Slip Bonus / THR', 'Total diterima', $money(5500000)]],
            'payroll' => [Templates\PayrollSummary::class, ['period' => 'Desember 2026', 'employees' => [
                ['name' => 'Ani', 'department' => 'Toko', 'earnings' => 100, 'deductions' => 10],
                ['name' => 'Budi', 'department' => 'Gudang', 'earnings' => 200, 'deductions' => 0],
                ['name' => 'Cici', 'department' => 'Toko', 'earnings' => 300, 'deductions' => 0],
            ]], ['Rekap Gaji', 'Toko', 'Gudang', 'Subtotal', $money(390), 'Total', $money(590)]],
        ];
    }

    /**
     * @param class-string<Template> $class
     * @param array<string, mixed>   $data
     * @param list<string>           $expected
     */
    #[DataProvider('templates')]
    public function test_a_template_shows_its_data(string $class, array $data, array $expected): void
    {
        $company = ['name' => 'Toko Maju', 'address' => 'Jl. Melati'];
        $texts = $this->texts(Pdf::template(new $class($data + ['company' => $company]))->output());

        foreach ([...$expected, 'Toko Maju'] as $text) {
            $this->assertContains($text, $texts);
        }
    }

    public function test_labels_title_stamp_and_theme_can_be_changed(): void
    {
        $pdf = Pdf::template(new Templates\Invoice([
            'number' => '1', 'date' => '2026-12-24', 'items' => [['name' => 'A', 'price' => 1]],
            'title' => 'Faktur Pajak', 'labels' => ['Item' => 'Produk'], 'stamp' => 'LUNAS',
            'totals' => ['Subtotal' => 1000, 'PPN' => 110, 'Total' => 1110],
        ]))->theme('bold')->text('Tambahan')->output();
        $texts = $this->texts($pdf);

        foreach (['Faktur Pajak', 'Produk', 'PPN', 'Tambahan', 'Terbilang: Seribu seratus sepuluh rupiah'] as $text) {
            $this->assertContains($text, $texts);
        }

        $this->assertMatchesRegularExpression('/\/Faint gs .*\(LUNAS\) Tj/', $this->streams($pdf));
    }

    public function test_missing_data_is_named(): void
    {
        $this->expectException(PdfException::class);
        $this->expectExceptionMessage('"number"');

        Pdf::template(new Templates\Invoice(['items' => [['name' => 'A', 'price' => 1]]]));
    }

    public function test_tables_can_group_and_add_up(): void
    {
        $rows = [['kind' => 'a', 'n' => 1], ['kind' => 'b', 'n' => 2], ['kind' => 'a', 'n' => 3]];
        $texts = $this->texts(Pdf::make()->table($rows, ['kind' => 'Kind', 'n' => Column::number('N')], sum: ['n'])->output());

        $this->assertSame(['Kind', 'N', 'a', '1', 'b', '2', 'a', '3', 'Total', '6'], $texts);
    }

    private function streams(string $pdf): string
    {
        preg_match_all('/<< \/Filter \/FlateDecode \/Length (\d+) >>\nstream\n/', $pdf, $matches, PREG_OFFSET_CAPTURE);
        $content = '';

        foreach ($matches[0] as $i => $match) {
            $content .= gzuncompress(substr($pdf, $match[1] + strlen($match[0]), (int) $matches[1][$i][0]));
        }

        return $content;
    }

    /**
     * @return list<string>
     */
    private function texts(string $pdf): array
    {
        preg_match_all('/T[dm] \((.*)\) Tj ET/m', $this->streams($pdf), $matches);

        return array_map(static fn (string $text): string => strtr($text, ['\\\\' => '\\', '\\(' => '(', '\\)' => ')']), $matches[1]);
    }
}
