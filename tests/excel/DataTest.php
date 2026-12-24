<?php

declare(strict_types=1);

namespace Exora\Tests\Excel;

use Exora\Excel\Data;
use Exora\Excel\Excel;
use Exora\Excel\ExcelException;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class DataTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        if (!class_exists(ZipArchive::class) || !class_exists(\XMLReader::class)) {
            $this->markTestSkipped('ext-zip and ext-xmlreader are needed.');
        }
    }

    protected function tearDown(): void
    {
        array_map('unlink', $this->files);
        $this->files = [];
    }

    public function test_joined_values_in_column_a_are_split_and_pivoted(): void
    {
        $data = $this->packed(['Coffee;Jan;1.500', 'Tea;Feb;2', 'Coffee;Feb;3,5'])
            ->splitColumn('A', into: ['product', 'month', 'quantity']);

        $this->assertSame([
            1 => ['product' => 'Coffee', 'month' => 'Jan', 'quantity' => 1500],
            2 => ['product' => 'Tea', 'month' => 'Feb', 'quantity' => 2],
            3 => ['product' => 'Coffee', 'month' => 'Feb', 'quantity' => 3.5],
        ], iterator_to_array($data->rows()));
        $this->assertSame([], $data->problems());

        $path = $this->path('xlsx');
        $data->pivot(rows: 'product', columns: 'Month', sum: 'quantity')->save($path);
        $this->assertSame(['Data', 'Pivot'], Excel::sheets($path));
        $this->assertSame(3, Excel::open($path, sheet: 'Data')->count());
        $this->assertSame(3, Excel::open($path, sheet: 1)->count());
    }

    public function test_a_heading_row_is_recognised_but_data_is_never_taken_for_one(): void
    {
        $into = ['product', 'quantity'];

        foreach (['Barang;Jumlah', 'Product;Quantity'] as $heading) {
            $this->assertSame(1, $this->packed([$heading, 'Kopi;5'])->splitColumn('A', into: $into)->count(), $heading);
        }

        // All text and no sign of a heading: keep it.
        $this->assertSame(2, $this->packed(['Kopi;Jan', 'Teh;Feb'])->splitColumn('A', into: ['a', 'b'])->count());
        $this->assertSame(1, $this->packed(['Kopi;Jan', 'Teh;Feb'], headings: true)->splitColumn('A', into: ['a', 'b'])->count());
    }

    public function test_bad_rows_are_listed_and_refused_until_skipped(): void
    {
        $data = $this->packed(['Kopi;1', 'Teh', 'Susu;banyak', 'Jahe;4;x', 'Gula;5', 'Sirup;6'])->splitColumn('A', into: ['item', 'n']);

        $this->assertSame([2, 3, 4], array_keys($data->problems()));
        $this->assertStringContainsString('"banyak"', $data->problems()[3][0]);
        $this->assertSame([1, 5, 6], array_keys($data->preview()));

        try {
            $data->workbook();
            $this->fail('Problems were accepted.');
        } catch (ExcelException $e) {
            $this->assertStringContainsString('3 rows', $e->getMessage());
        }

        $data->skipProblems()->workbook()->output();
    }

    public function test_numbers_and_dates_follow_the_locale_and_codes_stay_text(): void
    {
        $rows = [['n', 'date', 'phone', 'code'], ['Rp 1.500.000', '24/12/2026', '0812', 'A1'], ['-2,5', '01-02-2026', '0813', '7']];
        $this->assertSame([
            ['n' => 1500000, 'date' => '2026-12-24', 'phone' => '0812', 'code' => 'A1'],
            ['n' => -2.5, 'date' => '2026-02-01', 'phone' => '0813', 'code' => '7'],
        ], array_values(iterator_to_array($this->open($rows, 'id')->rows())));
        $this->assertSame(1500000, array_values($this->open([['n'], ['1,500,000']], 'en')->preview())[0]['n']);
        $this->assertSame('2026-12-24', array_values($this->open([['d'], ['12/24/2026']], 'en')->preview())[0]['d']);
    }

    public function test_unpivot_turns_columns_into_rows(): void
    {
        $data = $this->open([['Item', 'Jan', 'Feb'], ['Kopi', 1, 2], ['Teh', null, 3]])->unpivot(['Jan', 'C'], 'month', 'qty');

        $this->assertSame([
            ['item' => 'Kopi', 'month' => 'Jan', 'qty' => 1],
            ['item' => 'Kopi', 'month' => 'Feb', 'qty' => 2],
            ['item' => 'Teh', 'month' => 'Feb', 'qty' => 3],
        ], array_values(iterator_to_array($data->rows())));
    }

    public function test_headings_are_matched_and_titles_skipped(): void
    {
        $data = $this->open([['Price list'], ['Nama Barang', 'Harga Jual'], ['Kopi', 5]], skip: 1)
            ->fields(['name' => 'nama_barang', 'price' => ['harga', 'HargaJual']]);

        $this->assertSame(['name', 'price'], $data->columns());
        $this->assertSame([3 => ['name' => 'Kopi', 'price' => 5]], $data->preview());
    }

    public function test_an_already_split_csv_works_the_same(): void
    {
        $path = $this->path('csv');
        file_put_contents($path, "Kopi;Jan;10\nTeh;Feb;20\nSusu;9\n");

        $data = Excel::open($path)->splitColumn('A', into: ['product', 'month', 'qty']);
        $this->assertSame(['product' => 'Kopi', 'month' => 'Jan', 'qty' => 10], $data->preview()[1]);
        $this->assertSame([3], array_keys($data->problems()));
    }

    public function test_unclear_requests_are_refused(): void
    {
        foreach ([
            fn (): mixed => $this->packed(['abc'])->splitColumn('A', into: ['a', 'b']),
            fn (): mixed => $this->packed(['a;b'])->splitColumn('Z', by: ';'),
            fn (): mixed => $this->packed(['a;b'])->splitColumn('A', into: ['x', 'x']),
            fn (): mixed => $this->open([['a'], [1]])->unpivot([]),
        ] as $number => $mistake) {
            try {
                $mistake();
                $this->fail("Mistake {$number} was accepted.");
            } catch (ExcelException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @param list<string> $lines one joined value per cell of column A
     */
    private function packed(array $lines, ?bool $headings = null): Data
    {
        return $this->open(array_map(static fn (string $line): array => [$line], $lines), headings: $headings);
    }

    /**
     * @param list<list<mixed>> $rows
     */
    private function open(array $rows, string $locale = 'id', int $skip = 0, ?bool $headings = null): Data
    {
        $path = $this->path('xlsx');
        Excel::save($path, $rows);

        return Excel::open($path, skip: $skip, headings: $headings, locale: $locale);
    }

    private function path(string $extension): string
    {
        return $this->files[] = sys_get_temp_dir() . '/exora-' . uniqid('', true) . '.' . $extension;
    }
}
