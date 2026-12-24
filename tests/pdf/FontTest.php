<?php

declare(strict_types=1);

namespace Exora\Tests\Pdf;

use Exora\Pdf\Engine\TrueType;
use Exora\Pdf\Pdf;
use Exora\Pdf\PdfException;
use PHPUnit\Framework\TestCase;

/**
 * Uses the free DejaVu font that comes with Dompdf, a development dependency.
 */
class FontTest extends TestCase
{
    private const FOLDER = __DIR__ . '/../../vendor/dompdf/dompdf/lib/fonts/';

    protected function setUp(): void
    {
        if (!is_file(self::FOLDER . 'DejaVuSans.ttf')) {
            $this->markTestSkipped('dompdf is not installed.');
        }

        Pdf::font('dejavu', self::FOLDER . 'DejaVuSans.ttf', bold: self::FOLDER . 'DejaVuSans-Bold.ttf');
    }

    public function test_text_beyond_western_europe_is_embedded_and_can_be_copied(): void
    {
        $pdf = Pdf::make()->font('dejavu')->theme('bold')->title('Привет')->text('Ωμέγα é')->output();

        $this->assertSame(2, substr_count($pdf, '/Subtype /Type0'), 'regular and bold, despite theme() coming after font()');
        $this->assertStringNotContainsString('/Helvetica', $pdf);
        // The ToUnicode table maps glyphs back to the characters.
        foreach (['041F', '03A9', '00E9'] as $character) {
            $this->assertStringContainsString("<{$character}>", $pdf);
        }

        $this->assertMatchesRegularExpression('/BaseFont \/[A-Z]{6}\+DejaVuSans-Bold /', $pdf);
        $full = filesize(self::FOLDER . 'DejaVuSans.ttf') + filesize(self::FOLDER . 'DejaVuSans-Bold.ttf');
        $this->assertLessThan($full / 8, strlen($pdf));
    }

    public function test_the_subset_keeps_what_accented_letters_are_built_from(): void
    {
        $font = TrueType::load(self::FOLDER . 'DejaVuSans.ttf');
        $glyph = $font->glyph(0x00E9);
        $this->assertGreaterThan(0, $glyph);

        $subset = $font->subset([$glyph]);
        $path = (string) tempnam(sys_get_temp_dir(), 'ttf');
        file_put_contents($path, $subset);

        try {
            // Still a readable font (without "cmap" it cannot be loaded again).
            $this->assertStringStartsWith("\x00\x01\x00\x00", $subset);
            $this->assertStringContainsString('glyf', substr($subset, 0, 200));
            $this->assertLessThan(strlen((string) file_get_contents(self::FOLDER . 'DejaVuSans.ttf')) / 8, strlen($subset));
        } finally {
            unlink($path);
        }
    }

    public function test_long_words_are_cut_between_characters(): void
    {
        $pdf = Pdf::make([40, 100])->font('dejavu')->text(str_repeat('Ж', 60))->output();

        $this->assertStringContainsString('<0416>', $pdf);
        $this->assertStringNotContainsString('<003F>', $pdf);
    }

    public function test_bad_fonts_are_named(): void
    {
        $this->expectException(PdfException::class);
        $this->expectExceptionMessage('TrueType');

        TrueType::load(__FILE__);
    }

    public function test_an_unregistered_font_is_refused(): void
    {
        $this->expectException(PdfException::class);
        Pdf::make()->font('nothing')->text('a')->output();
    }
}
