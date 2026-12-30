<?php

declare(strict_types=1);

namespace Exora\Tests\Core;

use Exora\Cache\FileStore;
use Exora\Core\Support\AtomicFile;
use Exora\Session\FileSessionStore;
use PHPUnit\Framework\TestCase;

/** S-01 of the 1.11.0 audit: Windows cannot rename over a file that is open. */
class AtomicFileTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/exora_atomic_' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory . '/{,.}[!.]*', GLOB_BRACE) ?: []);
        rmdir($this->directory);
    }

    public function testSessionAndCacheCanBeWrittenWhileAnotherRequestReads(): void
    {
        $session = new FileSessionStore($this->directory);
        $session->write('abc', ['n' => 1], 120);
        $cache = new FileStore($this->directory);
        $cache->put('k', 1);
        $handles = array_map(static fn (string $file) => fopen($file, 'r'), glob($this->directory . '/*') ?: []);

        try {
            $session->write('abc', ['n' => 2], 120);
            self::assertTrue($cache->put('k', 2));
        } finally {
            array_map(static fn ($handle) => $handle === false || fclose($handle), $handles);
        }

        self::assertSame(['n' => 2], $session->read('abc'));
        self::assertSame(2, $cache->get('k'));
        self::assertSame([], glob($this->directory . '/*.tmp'));
    }

    public function testReadsBackWhatWasWritten(): void
    {
        $file = $this->directory . '/a';

        self::assertNull(AtomicFile::read($file));
        self::assertTrue(AtomicFile::write($file, 'a long first version'));
        self::assertTrue(AtomicFile::write($file, 'short'));
        self::assertSame('short', AtomicFile::read($file));
        self::assertFalse(AtomicFile::write($this->directory . '/missing/a', 'x'));
    }
}
