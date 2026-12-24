<?php

declare(strict_types=1);

namespace Exora\Tests\Excel;

use Exora\Excel\Column;
use Exora\Excel\Excel;
use Exora\Excel\ExcelException;
use Exora\Excel\Workbook;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class WorkbookTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(ZipArchive::class) || !class_exists(\XMLReader::class)) {
            $this->markTestSkipped('ext-zip and ext-xmlreader are needed.');
        }
    }

    public function test_values_formats_and_totals(): void
    {
        $parts = $this->parts(Excel::make()->sheet('Sales', [
            ['date' => '2026-12-24', 'code' => '007', 'qty' => '2', 'price' => '1500.50', 'rate' => 0.11],
            ['date' => '2026-12-25', 'code' => '008', 'qty' => 3, 'price' => 100, 'rate' => null],
        ], [
            'date' => Column::date('Date'),
            'code' => Column::text('Code'),
            'qty' => Column::number('Qty'),
            'price' => Column::money('Price', 'USD'),
            'rate' => Column::percent('Rate'),
        ])->totals(['qty' => 'sum', 'price' => 'max']));
        $sheet = $parts['xl/worksheets/sheet1.xml'];

        $this->assertStringContainsString('<c r="A2" s="', $sheet);
        $this->assertStringContainsString('<v>46380</v>', $sheet, '24 December 2026 as Excel counts it');
        $this->assertStringContainsString('<t xml:space="preserve">007</t>', $sheet);
        $this->assertStringContainsString('<v>1500.5</v>', $sheet);
        $this->assertMatchesRegularExpression('/<f>SUM\(C2:C3\)<\/f><v>5<\/v>/', $sheet);
        $this->assertMatchesRegularExpression('/<f>MAX\(D2:D3\)<\/f><v>1500.5<\/v>/', $sheet);
        $this->assertStringContainsString('&quot;$&quot;#,##0.00', $parts['xl/styles.xml']);
        $this->assertStringContainsString('numberStoredAsText="1"', $sheet);
    }

    public function test_only_formula_objects_become_formulas(): void
    {
        $sheet = $this->parts(Excel::make()->sheet('S', [
            ['a' => '=1+1', 'b' => Excel::formula('=A{row}*2')],
        ])->totals(['b' => 'sum']))['xl/worksheets/sheet1.xml'];

        $this->assertStringContainsString('<t xml:space="preserve">=1+1</t>', $sheet);
        $this->assertStringContainsString('<f>A2*2</f>', $sheet);
        $this->assertStringContainsString('<f>SUM(B2:B2)</f></c>', $sheet, 'no stored result over formulas');
        $this->assertSame(1, substr_count($sheet, '<f>A2'));
    }

    public function test_the_design_options(): void
    {
        $parts = $this->parts(Excel::make()->theme('bold')
            ->sheet('Stock', [['item' => 'Kopi', 'left' => 2, 'status' => 'ok']])
            ->title('Stock', 'December')->freezeHeader()->autoFilter()->landscape()->paper('F4')->fitToWidth()
            ->highlight('left', '<', 5)->highlight('status', '=', 'say "no"')->dropdown('status', ['ok', 'low'])->between('left', 0, 10)->rowHeight(20));
        $sheet = $parts['xl/worksheets/sheet1.xml'];

        foreach ([
            '<pane ySplit="4" topLeftCell="A5"', '<autoFilter ref="A4:C5"/>', '<mergeCell ref="A1:C1"/>', '<mergeCell ref="A2:C2"/>',
            'sqref="B5:B5"><cfRule type="cellIs"', '<formula>&quot;say &quot;&quot;no&quot;&quot;&quot;</formula>', 'type="list"', 'type="decimal"',
            'paperSize="14" orientation="landscape" fitToWidth="1"', 'ht="20"',
        ] as $expected) {
            $this->assertStringContainsString($expected, $sheet);
        }

        $this->assertStringContainsString("'Stock'!\$4:\$4", html_entity_decode($parts['xl/workbook.xml'], ENT_QUOTES | ENT_XML1));
        $this->assertStringContainsString('FF111111', $parts['xl/styles.xml']);
    }

    public function test_sheet_names_follow_excels_rules_and_models_work(): void
    {
        $model = new class () {
            public function __get(string $name): mixed
            {
                return $name === 'name' ? 'Budi' : null;
            }

            public function __isset(string $name): bool
            {
                return $name === 'name';
            }
        };
        $long = str_repeat('x', 40);
        $parts = $this->parts(Excel::make()->sheet("A/B: [1]", [$model], ['name' => 'Name'])->sheet($long, [])->sheet($long, [], ['a' => 'A']));
        $workbook = $parts['xl/workbook.xml'];

        $this->assertStringContainsString('name="A B 1"', $workbook);
        $this->assertStringContainsString('name="' . str_repeat('x', 31) . '"', $workbook);
        $this->assertStringContainsString('name="' . str_repeat('x', 27) . ' (2)"', $workbook);
        $this->assertStringContainsString('Budi', $parts['xl/worksheets/sheet1.xml']);
    }

    public function test_the_file_can_be_read_back(): void
    {
        $path = sys_get_temp_dir() . '/exora-' . uniqid() . '.xlsx';
        Excel::make()->sheet('S', [['name' => 'Ani', 'paid' => true, 'n' => 5]])->save($path);

        try {
            $this->assertSame([2 => ['name' => 'Ani', 'paid' => true, 'n' => 5]], iterator_to_array(Excel::read($path)));
        } finally {
            unlink($path);
        }
    }

    public function test_mistakes_are_named(): void
    {
        foreach ([
            static fn (): mixed => Excel::make()->freezeHeader(),
            static fn (): mixed => Excel::make()->sheet('S', [['a' => 1]])->totals(['b' => 'sum'])->output(),
            static fn (): mixed => Excel::make()->sheet('S', [])->totals(['a' => 'median']),
            static fn (): mixed => Excel::make()->sheet('S', [])->dropdown('a', ['x,y']),
            static fn (): mixed => Excel::make()->output(),
            static function (): void {
                Excel::make()->sheet('S', [])->save('a.csv');
            },
        ] as $mistake) {
            try {
                $mistake();
                $this->fail('Expected an ExcelException.');
            } catch (ExcelException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * Every part of the file, each checked to be well-formed XML.
     *
     * @return array<string, string>
     */
    private function parts(Workbook $workbook): array
    {
        $path = sys_get_temp_dir() . '/exora-' . uniqid() . '.xlsx';
        $workbook->save($path);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path));
        $parts = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $xml = (string) $zip->getFromIndex($i);
            $document = new \DOMDocument();
            $this->assertTrue($xml !== '' && $document->loadXML($xml), $name);
            $parts[$name] = $xml;
        }

        $zip->close();
        unlink($path);

        return $parts;
    }
}
