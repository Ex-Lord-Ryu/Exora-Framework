<?php

declare(strict_types=1);

namespace Exora\Tests\View;

use Exora\View\Compiler;
use PHPUnit\Framework\TestCase;

class UnknownDirectiveTest extends TestCase
{
    public function test_mistakes_are_reported_and_ordinary_text_is_not(): void
    {
        $found = [];
        $compiler = new Compiler();
        $compiler->onUnknownDirective(static function (string $name) use (&$found): void {
            $found[] = $name;
        });

        $compiler->compile('@forech($a as $b) @endIf @production @if(true) @endif');
        $this->assertSame(['forech', 'endIf', 'production'], $found);

        $found = [];
        $compiler->compile('info@auth.com @@forech @ariel <style>@media print {}</style> <script>x = "@iff";</script> {{-- @iff --}} @verbatim @iff @endverbatim');
        $this->assertSame([], $found);
    }
}
