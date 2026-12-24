<?php

declare(strict_types=1);

namespace Exora\Tests\Pdf;

use Exora\Pdf\Column;
use Exora\Pdf\Format;
use Exora\Pdf\Pdf;
use Exora\Pdf\PdfException;
use Exora\Pdf\Theme;
use PHPUnit\Framework\TestCase;

class DocumentTest extends TestCase
{
    public function test_the_file_is_well_formed(): void
    {
        $pdf = Pdf::make()->metadata('Laporan Ω')->title('Halo')->output();

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        $this->assertSame(1, preg_match('/startxref\n(\d+)\n/', $pdf, $start));
        $this->assertSame('xref', substr($pdf, (int) ($start[1] ?? 0), 4));
        preg_match_all('/^(\d{10}) 00000 n $/m', $pdf, $offsets);
        $this->assertNotEmpty($offsets[1]);

        foreach ($offsets[1] as $i => $offset) {
            $this->assertStringStartsWith(($i + 1) . ' 0 obj', substr($pdf, (int) $offset, 12));
        }

        $this->assertStringContainsString(bin2hex((string) mb_convert_encoding('Laporan Ω', 'UTF-16BE', 'UTF-8')), $pdf);
    }

    public function test_text_is_encoded_and_escaped(): void
    {
        $pages = $this->pages(Pdf::make()->text('Café (€5) \\ 日')->output());

        $this->assertSame(["Caf\xE9 (\x805) \\ ?"], $pages[0]);
    }

    public function test_long_text_wraps_and_right_alignment_ends_at_the_margin(): void
    {
        $pdf = Pdf::make()->text(str_repeat('kata ', 60))->output();
        $lines = $this->pages($pdf)[0];

        $this->assertGreaterThan(2, count($lines));
        $this->assertSame(str_repeat('kata ', 60), implode(' ', $lines));

        $stream = $this->streams(Pdf::make()->text('1.000', align: 'right')->output())[0];
        $this->assertSame(1, preg_match('/([\d.]+) [\d.]+ Td/', $stream, $at));
        // A4 is 595.28 wide, the margin 42.52; "1.000" in 10 pt Helvetica is 25.02.
        $this->assertEqualsWithDelta(595.28 - 42.52 - 25.02, (float) ($at[1] ?? 0), 0.05);
    }

    public function test_a_long_table_repeats_its_header_and_numbers_the_pages(): void
    {
        $rows = array_map(static fn (int $i): array => ['name' => "Row {$i}", 'qty' => $i], range(1, 120));
        $pages = $this->pages(Pdf::make()->pageNumbers(format: ':page/:pages')->table($rows, ['name' => 'Item', 'qty' => Column::number('Qty')])->output());

        $this->assertGreaterThan(2, count($pages));

        foreach ($pages as $i => $texts) {
            $this->assertContains('Item', $texts);
            $this->assertContains(($i + 1) . '/' . count($pages), $texts);
        }

        $all = array_merge(...$pages);
        $this->assertSame(array_column($rows, 'name'), array_values(array_filter($all, static fn (string $t): bool => str_starts_with($t, 'Row '))));
    }

    public function test_a_row_taller_than_a_page_is_split_without_losing_words(): void
    {
        $words = implode("\n", array_map(static fn (int $i): string => "line{$i}", range(1, 150)));
        $pages = $this->pages(Pdf::make()->pageNumbers(false)->table([['note' => $words]], ['note' => 'Note'])->output());

        $this->assertGreaterThan(1, count($pages));
        $this->assertSame(explode("\n", $words), array_values(array_filter(array_merge(...$pages), static fn (string $t): bool => $t !== 'Note')));
    }

    public function test_cells_come_from_objects_and_money_stays_on_one_line(): void
    {
        $item = new class () {
            public function __get(string $name): mixed
            {
                return ['name' => 'Kopi', 'price' => 1234567][$name] ?? null;
            }

            public function __isset(string $name): bool
            {
                return in_array($name, ['name', 'price'], true);
            }
        };

        $texts = $this->pages(Pdf::make([100, 100])->table([$item], ['name' => 'Item', 'price' => Column::money('Price')])->output())[0];

        $this->assertContains('Kopi', $texts);
        $this->assertContains(mb_convert_encoding(Format::money(1234567), 'Windows-1252', 'UTF-8'), $texts);
    }

    public function test_money_keeps_its_sign_and_currency(): void
    {
        $this->assertMatchesRegularExpression('/^-Rp\x{A0}5\D000$/u', Format::money(-5000));
        $this->assertMatchesRegularExpression('/^SGD\x{A0}1\D500\D00$/u', Format::money(1500, 'sgd'));
        $this->assertStringStartsNotWith('-', Format::money(-0.001));
    }

    public function test_columns_sit_side_by_side_and_must_fit_one_page(): void
    {
        $stream = $this->streams(Pdf::make()->columns([
            static fn ($left) => $left->text('L'),
            static fn ($right) => $right->text('R'),
        ])->output())[0];
        preg_match_all('/([\d.]+) ([\d.]+) Td/', $stream, $at);

        $this->assertSame($at[2][0], $at[2][1]);
        $this->assertGreaterThan((float) $at[1][0] + 200, (float) $at[1][1]);

        $this->expectException(PdfException::class);
        Pdf::make()->columns([static fn ($c) => $c->text(str_repeat("x\n", 100))])->output();
    }

    public function test_header_and_footer_repeat(): void
    {
        $document = static fn (bool $every) => Pdf::make('A5')->header(['name' => 'Toko', 'address' => 'Jalan 1'], $every)
            ->footer('Bye')->text('one')->pageBreak()->text('two');

        $pages = $this->pages($document(true)->output());
        $this->assertCount(2, $pages);
        $this->assertContains('Toko', $pages[1]);
        $this->assertContains('Bye', $pages[0]);
        $this->assertContains('Bye', $pages[1]);

        $this->assertNotContains('Toko', $this->pages($document(false)->output())[1]);
    }

    public function test_paper_sizes(): void
    {
        $this->assertStringContainsString('[0 0 595.28 841.89]', Pdf::make()->output());
        $this->assertStringContainsString('[0 0 595.28 419.53]', Pdf::make('a5', 'landscape')->output());
        $this->assertStringContainsString('[0 0 283.46 141.73]', Pdf::make([100, 50])->style(['margin' => 5])->output());

        $this->expectException(PdfException::class);
        Pdf::make('A9');
    }

    public function test_themes_can_be_changed_but_not_misspelled(): void
    {
        $theme = Theme::bold()->with(['accent' => '#ff0000']);
        $stream = $this->streams(Pdf::make()->theme($theme)->title('Red')->output())[0];

        $this->assertStringContainsString('1.000 0.000 0.000 rg', $stream);
        $this->assertSame('#111111', Theme::bold()->accent);

        $this->expectException(PdfException::class);
        $theme->with(['colour' => '#000000']);
    }

    public function test_a_jpg_and_a_plain_png_are_embedded_as_they_are(): void
    {
        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC');
        $pdf = Pdf::make()->image($png, width: 10)->image($png, width: 10)->output();

        $this->assertSame(2, substr_count($pdf, '/Subtype /Image'));
        $this->assertStringContainsString('/Predictor 15', $pdf);
    }

    public function test_a_transparent_png_gets_a_mask(): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('ext-gd is not enabled.');
        }

        $image = imagecreatetruecolor(4, 4);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        $pdf = Pdf::make()->image((string) ob_get_clean())->output();

        $this->assertStringContainsString('/SMask', $pdf);
    }

    public function test_images_are_never_fetched_from_the_network(): void
    {
        $this->expectException(PdfException::class);
        Pdf::make()->image('https://example.test/logo.png');
    }

    /**
     * The decompressed content of each page.
     *
     * @return list<string>
     */
    private function streams(string $pdf): array
    {
        preg_match_all('/<< \/Filter \/FlateDecode \/Length (\d+) >>\nstream\n/', $pdf, $matches, PREG_OFFSET_CAPTURE);

        return array_map(
            static fn (array $match, array $length): string => (string) gzuncompress(substr($pdf, $match[1] + strlen($match[0]), (int) $length[0])),
            $matches[0],
            $matches[1],
        );
    }

    /**
     * The texts written on each page, in the order they were drawn.
     *
     * @return list<list<string>>
     */
    private function pages(string $pdf): array
    {
        return array_map(static function (string $stream): array {
            preg_match_all('/Td \((.*)\) Tj ET$/m', $stream, $matches);

            return array_map(static fn (string $text): string => strtr($text, ['\\\\' => '\\', '\\(' => '(', '\\)' => ')']), $matches[1]);
        }, $this->streams($pdf));
    }
}
