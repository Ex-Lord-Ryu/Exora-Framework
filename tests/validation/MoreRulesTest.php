<?php

declare(strict_types=1);

namespace Exora\Tests\Validation;

use Exora\Http\Message\UploadedFile;
use Exora\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

enum Fuel: int
{
    case Petrol = 1;
}

class MoreRulesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, mixed, bool}>
     */
    public static function values(): iterable
    {
        yield 'after a field' => ['after:start', '2026-02-01', true];
        yield 'not after' => ['after:start', '2026-01-01', false];
        yield 'after_or_equal' => ['after_or_equal:start', '2026-01-10', true];
        yield 'before a date' => ['before:2030-01-01', '2026-02-01', true];
        yield 'date_equals' => ['date_equals:start', '2026-01-10', true];
        yield 'not a date' => ['after:start', 'soon', false];
        yield 'uuid' => ['uuid', '7c9e6679-7425-40de-944b-e07fc1f90ae7', true];
        yield 'not uuid' => ['uuid', '123', false];
        yield 'starts_with' => ['starts_with:AB,CD', 'CD-1', true];
        yield 'ends_with' => ['ends_with:.id', 'exora.com', false];
        yield 'lowercase' => ['lowercase', 'Budi', false];
        yield 'two decimals' => ['decimal:2', '10.50', true];
        yield 'too many' => ['decimal:0,2', '1.234', false];
        yield 'whole' => ['decimal:0,2', 5, true];
        yield 'enum' => ['enum:' . Fuel::class, '1', true];
        yield 'not enum' => ['enum:' . Fuel::class, '2', false];
        yield 'timezone' => ['timezone', 'Asia/Jakarta', true];
        yield 'prohibited' => ['prohibited', 'x', false];
    }

    #[DataProvider('values')]
    public function test_rule(string $rule, mixed $value, bool $passes): void
    {
        $validator = Validator::make(['start' => '2026-01-10', 'field' => $value], ['field' => $rule]);

        $this->assertSame($passes, $validator->passes(), $validator->errors()->first('field') ?? '');
    }

    public function test_rows_compare_with_their_own_start_and_bail_stops(): void
    {
        $rows = ['rows' => [['from' => '2026-01-01', 'to' => '2026-02-01'], ['from' => '2026-03-01', 'to' => '2026-02-01']]];
        $validator = Validator::make($rows, ['rows.*.to' => 'after:rows.*.from']);
        $this->assertSame(['rows.1.to'], array_keys($validator->errors()->toArray()));

        $validator = Validator::make(['field' => 'ab'], ['field' => 'bail|uuid|min:5']);
        $validator->passes();
        $this->assertCount(1, $validator->errors()->toArray()['field']);
    }

    public function test_images_by_type_and_size(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'exora-img');
        // A 1x1 PNG.
        file_put_contents($path, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $file = new UploadedFile($path, 'dot.png', 'image/png', (int) filesize($path));

        $this->assertTrue(Validator::make(['photo' => $file], ['photo' => 'mimetypes:image/png|dimensions:max_width=10,height=1'])->passes());
        $this->assertFalse(Validator::make(['photo' => $file], ['photo' => 'dimensions:min_width=100'])->passes());
        unlink($path);
    }

    public function test_only_web_addresses_and_uncommon_passwords(): void
    {
        $passes = static fn (mixed $value, string $rule): bool => !(new \Exora\Validation\Validator(['x' => $value], ['x' => $rule]))->fails();

        $this->assertTrue($passes('https://exora.test/a', 'url'));
        $this->assertTrue($passes('ftp://files.test', 'url:ftp'));

        foreach (['javascript://alert(1)%0Aalert(2)', 'file:///etc/passwd', 'ftp://x.test'] as $address) {
            $this->assertFalse($passes($address, 'url'), $address);
        }

        $this->assertFalse($passes('Password123', 'uncommon_password'));
        $this->assertFalse($passes('aaaaaaaa', 'uncommon_password'));
        $this->assertTrue($passes('kuda-makan-rumput', 'uncommon_password'));
    }

    public function test_a_pattern_may_hold_commas(): void
    {
        $passes = static fn (string $value): bool => !(new \Exora\Validation\Validator(['x' => $value], ['x' => 'string|regex:/^[0-9]{2,4}$/']))->fails();

        $this->assertTrue($passes('123'));
        $this->assertFalse($passes('12345'));
    }
}
