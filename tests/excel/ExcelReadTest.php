<?php

declare(strict_types=1);

namespace Exora\Tests\Excel;

use Exora\Core\Application;
use Exora\Core\DefaultProviders;
use Exora\Database\DatabaseManager;
use Exora\Database\DB;
use Exora\Excel\Excel;
use Exora\Excel\ExcelException;
use Exora\Http\Message\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class ExcelReadTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/exora-read-' . uniqid();
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function test_what_was_saved_is_read_back(): void
    {
        foreach (['.csv', '.xlsx'] as $extension) {
            if ($extension === '.xlsx' && !class_exists(ZipArchive::class)) {
                continue;
            }

            Excel::save($this->path . $extension, [['=1+1', 'é <&>', '0812', null, "dua\nbaris"]], ['Nama Lengkap', 'B', 'C', 'D', 'E']);
            $rows = iterator_to_array(Excel::read($this->path . $extension));
            unlink($this->path . $extension);

            $this->assertSame([2 => ['nama_lengkap' => '=1+1', 'b' => 'é <&>', 'c' => '0812', 'd' => null, 'e' => "dua\nbaris"]], $rows, $extension);
        }
    }

    public function test_csv_with_semicolons_and_a_windows_encoding(): void
    {
        file_put_contents($this->path, "nama;harga\r\nCaf\xE9;1,5\r\n;\r\nTeh;2\r\n");

        $this->assertSame(
            [2 => ['nama' => 'Café', 'harga' => '1,5'], 4 => ['nama' => 'Teh', 'harga' => '2']],
            iterator_to_array(Excel::read($this->path)),
        );
    }

    public function test_xlsx_with_shared_strings_dates_and_gaps(): void
    {
        $this->workbook(
            '<row r="2"><c r="A2" t="s"><v>0</v></c><c r="C2" s="1"><v>46014</v></c><c r="D2" s="2"><v>46014.5</v></c>'
            . '<c r="E2"><v>7</v></c><c r="F2" t="b"><v>0</v></c><c r="G2" t="str"><f>A1</f><v>hasil</v></c><c r="H2" t="e"><v>#REF!</v></c></row>',
            [
                'xl/sharedStrings.xml' => '<sst><si><r><t>Bu</t></r><r><t xml:space="preserve">di </t></r><rPh><t>x</t></rPh></si></sst>',
                'xl/styles.xml' => '<styleSheet><numFmts><numFmt numFmtId="164" formatCode="dd/mm/yyyy hh:mm"/></numFmts>'
                    . '<cellStyleXfs><xf numFmtId="14"/></cellStyleXfs><cellXfs><xf numFmtId="0"/><xf numFmtId="14"/><xf numFmtId="164"/></cellXfs></styleSheet>',
            ],
        );

        $this->assertSame(
            [2 => ['Budi ', null, '2025-12-23', '2025-12-23 12:00:00', 7, false, 'hasil']],
            iterator_to_array(Excel::read($this->path, headings: false)),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badSheets(): iterable
    {
        yield 'a column far away' => ['<row><c r="ZZZ1"><v>1</v></c></row>', 'too many columns'];
        yield 'a truncated file' => ['<row><c><v>1</v></c>', 'damaged'];
    }

    #[DataProvider('badSheets')]
    public function test_hostile_sheets_are_refused(string $rows, string $message): void
    {
        $this->workbook($rows);
        $this->expectException(ExcelException::class);
        $this->expectExceptionMessage($message);
        iterator_to_array(Excel::read($this->path, headings: false));
    }

    public function test_entities_old_formats_and_oversized_files_are_refused(): void
    {
        foreach (['.xls' => "\xD0\xCF\x11\xE0rest", 'binary' => "\x89PNG\0\0"] as $name => $contents) {
            file_put_contents($this->path, $contents);
            $this->assertRefused($name);
        }

        $this->workbook('', ['xl/sharedStrings.xml' => '<!DOCTYPE sst [<!ENTITY a "aaaa">]><sst><si><t>&a;</t></si></sst>']);
        $this->assertRefused('entities');

        // A few kilobytes that unpack past the limit.
        $this->workbook('', ['xl/sharedStrings.xml' => '<sst>' . str_repeat(' ', 21 * 1024 * 1024) . '</sst>']);
        $this->assertRefused('zip bomb');
    }

    public function test_row_limit(): void
    {
        file_put_contents($this->path, "a\n1\n2\n3\n");
        $this->expectException(ExcelException::class);
        iterator_to_array(Excel::read($this->path, maxRows: 2));
    }

    public function test_import_saves_every_row_or_none(): void
    {
        $app = new Application(sys_get_temp_dir());
        $app->registerProviders(DefaultProviders::all());
        $app->bootstrap();
        $manager = new DatabaseManager(['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:']]]);
        $app->instance(DatabaseManager::class, $manager);
        DB::setManager($manager);

        try {
            $manager->connection()->statement('create table people (name text, email text)');
            $rules = ['nama' => 'required', 'email' => 'required|email|unique:people,email'];
            $save = static fn (array $row) => DB::table('people')->insert(['name' => $row['nama'], 'email' => $row['email']]);

            file_put_contents($this->path, "Nama,Email,Admin\nAni,ani@a.test,1\n,budi@a.test,1\nCici,ani@a.test,1\n");
            $result = Excel::import($this->path, $rules, $save);
            $this->assertFalse($result->successful());
            $this->assertSame([3, 4], array_keys($result->errors));
            $this->assertSame(0, DB::table('people')->count());

            // A duplicate inside the file is caught by "unique".
            file_put_contents($this->path, "Nama,Email\nAni,ani@a.test\nCici,ani@a.test\n");
            $this->assertSame([3], array_keys(Excel::import($this->path, $rules, $save)->errors));
            $this->assertSame(0, DB::table('people')->count());

            file_put_contents($this->path, "Nama,Email\nAni,ani@a.test\nBudi,budi@a.test\n");
            $upload = new UploadedFile($this->path, 'x.csv', 'text/csv', 10, UPLOAD_ERR_OK);
            $this->assertSame(2, Excel::import($upload, $rules, $save)->imported);
            $this->assertSame(2, DB::table('people')->count());
        } finally {
            DB::setManager(null);
            Application::setInstance(null);
        }
    }

    private function assertRefused(string $case): void
    {
        try {
            iterator_to_array(Excel::read($this->path, headings: false));
            $this->fail("{$case} was read");
        } catch (ExcelException) {
            $this->addToAssertionCount(1);
        }
    }

    /**
     * A minimal workbook around these rows.
     *
     * @param array<string, string> $extra
     */
    private function workbook(string $rows, array $extra = []): void
    {
        if (!class_exists(ZipArchive::class)) {
            $this->markTestSkipped('ext-zip is not enabled.');
        }

        $relationships = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $parts = $extra + [
            'xl/workbook.xml' => '<workbook xmlns:r="' . $relationships . '"><sheets><sheet name="a" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships><Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/worksheets/sheet1.xml' => '<worksheet><sheetData>' . $rows . (str_contains($rows, '</row>') || $rows === '' ? '</sheetData></worksheet>' : ''),
        ];

        $zip = new ZipArchive();
        $zip->open($this->path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($parts as $name => $xml) {
            $zip->addFromString($name, $xml);
        }

        $zip->close();
    }
}
