<?php

declare(strict_types=1);

namespace Exora\Tests\Excel;

use Exora\Excel\Excel;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class ExcelTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/exora-' . uniqid() . '.xlsx';
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function test_xlsx_keeps_types_and_never_writes_formulas(): void
    {
        if (!class_exists(ZipArchive::class)) {
            $this->markTestSkipped('ext-zip is not enabled.');
        }

        Excel::save($this->path, [
            ['=1+1', 7, 1.5, true, null, '0812', "a<b&\"c\x01\nbaris", new \DateTimeImmutable('2026-12-23 08:00:00')],
        ], ['A', 'B']);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($this->path));

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $this->assertNotFalse(simplexml_load_string((string) $zip->getFromIndex($i)), (string) $zip->getNameIndex($i));
        }

        $sheet = simplexml_load_string((string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        $this->assertNotFalse($sheet);

        $cells = $sheet->sheetData->row[1]->c;
        $this->assertSame('1', (string) $sheet->sheetData->row[0]->c[0]['s']);
        $this->assertSame(['inlineStr', '=1+1'], [(string) $cells[0]['t'], (string) $cells[0]->is->t]);
        $this->assertCount(0, $cells[0]->f);
        $this->assertSame(['', '7'], [(string) $cells[1]['t'], (string) $cells[1]->v]);
        $this->assertSame('1.5', (string) $cells[2]->v);
        $this->assertSame(['b', '1'], [(string) $cells[3]['t'], (string) $cells[3]->v]);
        $this->assertSame('0812', (string) $cells[5]->is->t);
        $this->assertSame("a<b&\"c\nbaris", (string) $cells[6]->is->t);
        $this->assertSame('2026-12-23 08:00:00', (string) $cells[7]->is->t);
        $this->assertSame('H2', (string) $cells[7]['r']);
    }

    public function test_columns_past_z_are_named_like_excel(): void
    {
        if (!class_exists(ZipArchive::class)) {
            $this->markTestSkipped('ext-zip is not enabled.');
        }

        Excel::save($this->path, [range(1, 53)]);
        $zip = new ZipArchive();
        $zip->open($this->path);
        $xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        foreach (['Z1', 'AA1', 'AZ1', 'BA1'] as $reference) {
            $this->assertStringContainsString('r="' . $reference . '"', $xml);
        }
    }

    public function test_csv_download_neutralises_formulas(): void
    {
        $response = Excel::download('data.csv', [['=HYPERLINK("x")', '-5', -5, '@a', 'é, "x"']], ['nama']);

        $this->assertSame('text/csv; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        $this->assertSame(
            "\xEF\xBB\xBFnama\n\"'=HYPERLINK(\"\"x\"\")\",-5,-5,'@a,\"é, \"\"x\"\"\"\n",
            (string) $response->getBody(),
        );
    }
}
