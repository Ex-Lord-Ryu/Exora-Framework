<?php

declare(strict_types=1);

namespace Exora\Tests\Core;

use Exora\Core\Support\Currency;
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

    public function test_amounts_of_any_currency(): void
    {
        $id = Locale::choose('id', 'en') === 'id';

        $this->assertSame($id ? 'Rp 27.500.000' : 'Rp 27,500,000', Format::money('27500000.0000', 'IDR'));
        $this->assertSame($id ? '$1.250,50' : '$1,250.50', Format::money(1250.5, 'usd'));
        $this->assertSame($id ? '¥1.251' : '¥1,251', Format::money(1250.5, 'JPY'));
        $this->assertSame($id ? '-KD 2,500' : '-KD 2.500', Format::money(-2.5, 'KWD'));
        $this->assertSame($id ? 'BTC 1,00' : 'BTC 1.00', Format::money(1, 'BTC'));
        $this->assertSame('', Format::money(null));
        $this->assertGreaterThan(150, count(Currency::all()));
        $this->assertSame('27500000', Currency::plain('27500000.0000', 'IDR'));
        $this->assertSame('10.50', Currency::plain('10.5000', 'USD'));
        $this->assertSame('10.125', Currency::plain('10.1250', 'USD'));
    }
}
