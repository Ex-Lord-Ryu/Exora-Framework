<?php

declare(strict_types=1);

namespace Exora\Tests\Validation;

use Exora\Validation\Validator;
use PHPUnit\Framework\TestCase;

/** V-01 to V-04 of the 1.11.0 audit. */
class ValidationEdgeCaseTest extends TestCase
{
    public function testANullByteNeverMakesADate(): void
    {
        self::assertTrue(Validator::make(['d' => "2026-01-01\0"], ['d' => 'date_format:Y-m-d'])->fails());
        self::assertTrue(Validator::make(['d' => "2026-01-01\0x"], ['d' => 'date'])->fails());
    }

    public function testEveryWildcardIsExpanded(): void
    {
        $rules = ['items.*.tags.*' => 'required|string'];

        self::assertTrue(Validator::make(['items' => [['tags' => ['a', 'b']], ['tags' => ['c']]]], $rules)->passes());

        $errors = Validator::make(['items' => [['tags' => ['a']], ['tags' => [['no']]]]], $rules)->errors()->toArray();
        self::assertSame(['items.1.tags.0'], array_keys($errors));

        $missing = Validator::make(['items' => [['name' => 'a'], []]], ['items.*.name' => 'required'])->errors()->toArray();
        self::assertSame(['items.1.name'], array_keys($missing));

        self::assertTrue(Validator::make([['id' => 1], ['id' => 'x']], ['*.id' => 'integer'])->fails());
    }

    public function testRequiredUnlessTakesAListWithoutWarning(): void
    {
        self::assertTrue(Validator::make(['type' => ['x'], 'note' => ''], ['note' => 'required_unless:type,a'])->fails());
    }
}
