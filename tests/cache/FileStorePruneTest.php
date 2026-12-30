<?php

declare(strict_types=1);

namespace Exora\Tests\Cache;

use Exora\Cache\FileStore;
use PHPUnit\Framework\TestCase;

/** S-02 of the 1.11.0 audit: expired files must not pile up. */
class FileStorePruneTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/exora_prune_' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory . '/{,.}[!.]*', GLOB_BRACE) ?: []);
        @rmdir($this->directory);
    }

    public function testExpiredEntriesAreRemovedWithoutBeingReadAgain(): void
    {
        $store = new FileStore($this->directory, pruneChance: 1);
        $store->put('old', 'x', 0);
        $store->put('kept', 'y', 60);
        $store->put('forever', 'z');

        self::assertCount(2, glob($this->directory . '/*.cache') ?: []);
        self::assertSame('y', $store->get('kept'));
        self::assertSame('z', $store->get('forever'));
    }
}
