<?php

declare(strict_types=1);

namespace Exora\Tests\Core;

use Exora\Core\Support\Format;
use Exora\Core\Support\Locale;
use PHPUnit\Framework\TestCase;

class FormatTest extends TestCase
{
    public function test_numbers_and_dates_follow_the_locale(): void
    {
        $id = Locale::choose('id', 'en') === 'id';

        $this->assertSame($id ? '27.500.000' : '27,500,000', Format::number('27500000.00'));
        $this->assertSame($id ? '115,50' : '115.50', Format::number(115.5));
        $this->assertSame('', Format::number(null));
        $this->assertSame($id ? '1 Mei 2026' : '1 May 2026', Format::date('2026-05-01'));
        $this->assertSame($id ? '1 Mei 2026, 08:30' : '1 May 2026, 08:30', Format::date('2026-05-01 08:30:00', true));
        $this->assertSame('', Format::date(null));
        $this->assertSame('someday', Format::date('someday'));
    }
}
