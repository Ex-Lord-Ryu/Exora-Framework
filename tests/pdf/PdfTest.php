<?php

declare(strict_types=1);

namespace Exora\Tests\Pdf;

use Exora\Core\Application;
use Exora\Core\DefaultProviders;
use Exora\Http\Response;
use Exora\Pdf\Pdf;
use PHPUnit\Framework\TestCase;

class PdfTest extends TestCase
{
    public function test_html_becomes_a_pdf_download(): void
    {
        $response = Pdf::html('<h1>Laporan &amp; é</h1>')->landscape()->download('laporan.pdf');

        $this->assertSame('application/pdf', $response->getHeaderLine('Content-Type'));
        $this->assertSame('attachment; filename="laporan.pdf"; filename*=UTF-8\'\'laporan.pdf', $response->getHeaderLine('Content-Disposition'));
        $this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        $this->assertStringStartsWith('%PDF-', (string) $response->getBody());
        $this->assertStringStartsWith('inline;', Pdf::html('x')->inline('a.pdf')->getHeaderLine('Content-Disposition'));
    }

    public function test_a_view_is_rendered_first(): void
    {
        $base = sys_get_temp_dir() . '/exora-pdfview-' . uniqid();
        mkdir($base . '/resources/views', 0775, true);
        file_put_contents($base . '/resources/views/laporan.exo.php', '<h1>{{ $judul }}</h1>');
        $app = new Application($base);
        $app->registerProviders(DefaultProviders::all());
        $app->bootstrap();

        try {
            $this->assertStringStartsWith('%PDF-', Pdf::view('laporan', ['judul' => 'Halo'])->output());
        } finally {
            Application::setInstance(null);
        }
    }

    public function test_a_document_cannot_run_php(): void
    {
        $marker = sys_get_temp_dir() . '/exora-pdf-' . uniqid();
        Pdf::html('<script type="text/php">touch(' . var_export($marker, true) . ');</script>')->output();

        $this->assertFileDoesNotExist($marker);
    }

    public function test_download_names_cannot_break_the_header(): void
    {
        $header = Response::download('x', "../a\"b\r\nX: 1/é.txt", 'text/plain')->getHeaderLine('Content-Disposition');

        $this->assertStringNotContainsString("\r", $header);
        $this->assertStringNotContainsString("\n", $header);
        $this->assertStringContainsString('filename="', $header);
        $this->assertStringContainsString('%C3%A9', $header);
        $this->assertDoesNotMatchRegularExpression('#filename="[^"]*[/\\\\]#', $header);
    }
}
