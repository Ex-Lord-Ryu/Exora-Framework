<?php

declare(strict_types=1);

namespace Exora\Tests\Pdf;

use Exora\Pdf\Engine\Code128;
use Exora\Pdf\Engine\Qr;
use Exora\Pdf\Pdf;
use Exora\Pdf\PdfException;
use Exora\Pdf\Template;
use Exora\Pdf\Templates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The expected codes were checked once with the ZXing reader, for every QR
 * version of both correction levels.
 */
class ReceiptTest extends TestCase
{
    public function test_a_qr_code_stays_what_a_scanner_reads(): void
    {
        $matrix = Qr::matrix('https://exora.test/a?b=1');

        $this->assertCount(25, $matrix);
        $this->assertSame('4d3f5e1c73e7b6ac5240711ea947a0bf', $this->hash($matrix));
        $this->assertCount(177, Qr::matrix(str_repeat('x', 2953)));

        $this->expectException(PdfException::class);
        Qr::matrix(str_repeat('x', 2954));
    }

    public function test_code128_packs_digits_and_adds_a_checksum(): void
    {
        // Start B, "A", checksum 34, stop.
        $this->assertSame('2112141113231311232331112', implode('', Code128::widths('A')));
        // Start C, 12, 34, checksum 82, stop.
        $this->assertSame('2112321122321311231212412331112', implode('', Code128::widths('1234')));

        $this->expectException(PdfException::class);
        Code128::widths('é');
    }

    public function test_a_roll_is_one_page_as_tall_as_its_content(): void
    {
        $height = function (int $lines): float {
            $document = Pdf::make('58mm');

            for ($i = 0; $i < $lines; $i++) {
                $document->row("Item {$i}", 'Rp 1.000');
            }

            $pdf = $document->output();
            $this->assertStringContainsString('/Count 1 ', $pdf);
            $this->assertSame(1, preg_match('/\/MediaBox \[0 0 164\.41 ([\d.]+)\]/', $pdf, $box));

            return (float) ($box[1] ?? 0);
        };

        $this->assertGreaterThan($height(5) * 3, $height(100));
    }

    /**
     * @return array<string, array{class-string<Template>, array<string, mixed>, list<string>}>
     */
    public static function templates(): array
    {
        $money = static fn (int $value): string => "Rp\xA0" . number_format($value, 0, ',', '.');
        $statement = ['period' => 'Desember'];

        return [
            'income' => [Templates\IncomeStatement::class, $statement + ['revenue' => ['Jual' => 1000], 'cost_of_sales' => ['Beli' => 400], 'expenses' => ['Gaji' => 100], 'tax' => 50], ['Laporan Laba Rugi', 'Laba kotor', $money(600), 'Laba bersih', $money(450)]],
            'balance' => [Templates\BalanceSheet::class, $statement + ['assets' => ['Kas' => 900], 'liabilities' => ['Utang' => 300], 'equity' => ['Modal' => 600]], ['Neraca', 'Total kewajiban dan modal', $money(900)]],
            'cash flow' => [Templates\CashFlowStatement::class, $statement + ['operating' => ['Jual' => 500], 'investing' => ['Alat' => -200], 'opening_balance' => 100], ['Laporan Arus Kas', 'Saldo akhir', $money(400)]],
            'ledger' => [Templates\GeneralLedger::class, $statement + ['account' => 'Kas', 'opening_balance' => 100, 'entries' => [['date' => '2026-12-01', 'debit' => 50], ['date' => '2026-12-02', 'credit' => 30]]], ['Buku Besar', $money(150), $money(120)]],
            'table' => [Templates\TableReport::class, ['rows' => [['a' => 'satu']], 'columns' => ['a' => 'Kolom']], ['Laporan', 'Kolom', 'satu']],
            'sales' => [Templates\SalesReport::class, ['rows' => [['date' => '2026-12-01', 'number' => 'A', 'customer' => 'B', 'amount' => 70], ['date' => '2026-12-02', 'number' => 'C', 'customer' => 'D', 'amount' => 30]]], ['Laporan Penjualan', 'Total', $money(100)]],
            'stock' => [Templates\StockReport::class, ['rows' => [['code' => 'K', 'name' => 'Kopi', 'unit' => 'pak', 'stock' => 3, 'price' => 100]]], ['Laporan Stok', $money(300)]],
            'till' => [Templates\SalesReceipt::class, ['number' => 'T1', 'date' => '2026-12-24 14:05', 'items' => [['name' => 'Gula', 'quantity' => 1.5, 'price' => 1000]], 'paid' => 2000, 'change' => 500], ['Struk Belanja', "1,50 x {$money(1000)}", $money(1500), 'Kembali', '24 Desember 2026 14:05']],
            'parking' => [Templates\ParkingTicket::class, ['number' => 'PK1', 'entered_at' => '2026-12-24 09:12', 'plate' => 'D 1 A'], ['Karcis Parkir', 'D 1 A', 'PK1']],
            'queue' => [Templates\QueueTicket::class, ['number' => 'A-7', 'paper' => '58mm'], ['Nomor Antrean', 'A-7']],
            'transfer' => [Templates\TransferReceipt::class, ['date' => '2026-12-24', 'to' => 'Sari', 'amount' => 1000, 'fee' => 25], ['Bukti Transfer', 'Sari', $money(1025)]],
            'certificate' => [Templates\Certificate::class, ['name' => 'Siti', 'signatures' => ['Ketua' => 'Dewi']], ['Sertifikat', 'Siti', 'Dewi']],
            'letter' => [Templates\Letter::class, ['date' => '2026-12-24', 'body' => ['Halo.'], 'signer' => 'Sari', 'position' => 'Pemilik'], ['Halo.', 'Sari', 'Pemilik', '24 Desember 2026']],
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
        $pdf = Pdf::template(new $class($data))->output();
        preg_match_all('/<< \/Filter \/FlateDecode \/Length (\d+) >>\nstream\n/', $pdf, $matches, PREG_OFFSET_CAPTURE);
        $content = '';

        foreach ($matches[0] as $i => $match) {
            $content .= gzuncompress(substr($pdf, $match[1] + strlen($match[0]), (int) $matches[1][$i][0]));
        }

        preg_match_all('/Td \((.*)\) Tj ET/m', $content, $texts);

        foreach ($expected as $text) {
            $this->assertContains($text, $texts[1]);
        }
    }

    /**
     * @param array<int, array<int, bool>> $matrix
     */
    private function hash(array $matrix): string
    {
        return md5(implode("\n", array_map(static fn (array $row): string => implode('', array_map('intval', $row)), $matrix)));
    }
}
