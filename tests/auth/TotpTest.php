<?php

declare(strict_types=1);

namespace Exora\Tests\Auth;

use Exora\Auth\Totp;
use Exora\Pdf\QrCode;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    /** The secret of the RFC 6238 examples, "12345678901234567890", in base32. */
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function test_codes_match_the_published_examples(): void
    {
        // The RFC lists eight digits; apps show the last six.
        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037'] as $time => $code) {
            $this->assertSame($code, Totp::code(self::SECRET, intdiv($time, Totp::PERIOD)));
            $this->assertSame(intdiv($time, Totp::PERIOD), Totp::match(self::SECRET, $code, $time));
        }
    }

    public function test_only_one_step_of_drift_is_accepted(): void
    {
        $code = Totp::code(self::SECRET, 100);

        $this->assertSame(100, Totp::match(self::SECRET, $code, 101 * 30));
        $this->assertSame(100, Totp::match(self::SECRET, $code, 99 * 30));
        $this->assertNull(Totp::match(self::SECRET, $code, 102 * 30));
        $this->assertSame(32, strlen(Totp::secret()));
    }

    public function test_the_link_and_its_picture(): void
    {
        $uri = Totp::uri('ABC', 'a+b@example.test', 'My: App');
        $this->assertSame('otpauth://totp/My%20%20App:a%2Bb%40example.test?secret=ABC&issuer=My%20%20App', $uri);

        $svg = QrCode::svg($uri);
        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringNotContainsString('secret', $svg);
    }
}
