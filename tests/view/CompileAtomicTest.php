<?php

declare(strict_types=1);

namespace Exora\Tests\View;

use Exora\View\ViewFactory;
use PHPUnit\Framework\TestCase;

/** W-01 of the 1.11.0 audit: no request may run half a compiled template. */
class CompileAtomicTest extends TestCase
{
    public function testACompiledTemplateIsReplacedNotOverwritten(): void
    {
        $base = sys_get_temp_dir() . '/exora_compile_' . bin2hex(random_bytes(4));
        mkdir($base . '/views', 0775, true);
        file_put_contents($base . '/views/a.view.php', 'first');
        $views = new ViewFactory($base . '/views', $base . '/cache');
        $compiled = $views->compile($base . '/views/a.view.php');
        link($compiled, $base . '/reader');

        file_put_contents($base . '/views/a.view.php', 'second');
        $views->compile($base . '/views/a.view.php', $compiled);

        try {
            // Whoever had the old file still has all of it.
            self::assertStringContainsString('first', (string) file_get_contents($base . '/reader'));
            self::assertStringContainsString('second', (string) file_get_contents($compiled));
        } finally {
            array_map('unlink', [$base . '/reader', $compiled, $base . '/views/a.view.php']);
            rmdir($base . '/cache');
            rmdir($base . '/views');
            rmdir($base);
        }
    }
}
