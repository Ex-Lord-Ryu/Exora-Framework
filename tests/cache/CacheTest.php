<?php

declare(strict_types=1);

namespace Exora\Tests\Cache;

use Exora\Cache\ArrayStore;
use Exora\Cache\CacheManager;
use Exora\Cache\FileStore;
use PHPUnit\Framework\TestCase;

class CacheTest extends TestCase
{
    protected string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/exora-cache-' . uniqid();
    }

    protected function tearDown(): void
    {
        if (is_dir($this->dir)) {
            foreach (glob($this->dir . '/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($this->dir);
        }
    }

    public function test_array_store_basics(): void
    {
        $cache = new CacheManager(new ArrayStore());

        $this->assertNull($cache->get('missing'));
        $this->assertSame('fallback', $cache->get('missing', 'fallback'));

        $cache->put('name', 'Exora', 60);
        $this->assertSame('Exora', $cache->get('name'));
        $this->assertTrue($cache->has('name'));
        $this->assertFalse($cache->missing('name'));

        $cache->forget('name');
        $this->assertFalse($cache->has('name'));

        $cache->put('a', 1);
        $cache->put('b', 2);
        $cache->flush();
        $this->assertNull($cache->get('a'));
    }

    public function test_remember_and_remember_forever(): void
    {
        $cache = new CacheManager(new ArrayStore());
        $calls = 0;

        $value = $cache->remember('expensive', 60, function () use (&$calls): string {
            $calls++;

            return 'computed';
        });

        $this->assertSame('computed', $value);
        $this->assertSame(1, $calls);

        $this->assertSame('computed', $cache->remember('expensive', 60, function () use (&$calls): string {
            $calls++;

            return 'again';
        }));
        $this->assertSame(1, $calls);

        $this->assertSame('forever', $cache->rememberForever('k', fn (): string => 'forever'));
        $this->assertSame('forever', $cache->get('k'));
    }

    public function test_increment_and_decrement(): void
    {
        $cache = new CacheManager(new ArrayStore());

        $this->assertSame(1, $cache->increment('hits'));
        $this->assertSame(2, $cache->increment('hits'));
        $this->assertSame(7, $cache->increment('hits', 5));
        $this->assertSame(6, $cache->decrement('hits'));
    }

    public function test_ttl_helpers_accept_interval_and_datetime(): void
    {
        $cache = new CacheManager(new ArrayStore());

        $this->assertSame(60, $cache->seconds(60));
        $this->assertNull($cache->seconds(null));
        $this->assertSame(120, $cache->seconds(new \DateInterval('PT2M')));

        $future = new \DateTimeImmutable('+30 seconds');
        $seconds = $cache->seconds($future);
        $this->assertGreaterThanOrEqual(28, $seconds);
        $this->assertLessThanOrEqual(30, $seconds);

        $cache->put('soon', 'x', $future);
        $this->assertSame('x', $cache->get('soon'));
    }

    public function test_add_is_atomic_and_respects_existing(): void
    {
        $cache = new CacheManager(new ArrayStore());

        $this->assertTrue($cache->add('lock', 1, 5));
        $this->assertFalse($cache->add('lock', 2, 5));
        $this->assertSame(1, $cache->get('lock'));
    }

    public function test_file_store_round_trip_and_expiry(): void
    {
        $store = new FileStore($this->dir);
        $cache = new CacheManager($store);

        $cache->put('string', 'value', 60);
        $cache->put('array', ['a' => 1, 'b' => [2, 3]], 60);
        $cache->put('object', (object) ['x' => 'y'], 60);

        $this->assertSame('value', $cache->get('string'));
        $this->assertSame(['a' => 1, 'b' => [2, 3]], $cache->get('array'));
        $this->assertSame('y', $cache->get('object')->x);

        $this->assertTrue($cache->has('string'));
        $cache->forget('string');
        $this->assertFalse($cache->has('string'));

        // Expired item returns null.
        $cache->put('expired', 'old', -1);
        $this->assertNull($cache->get('expired'));

        $this->assertTrue($cache->add('once', 'v', 60));
        $this->assertFalse($cache->add('once', 'v2', 60));

        $cache->flush();
        $this->assertNull($cache->get('array'));
        $this->assertSame([], glob($this->dir . '/*.cache') ?: []);
    }

    public function test_file_store_persists_across_instances(): void
    {
        (new CacheManager(new FileStore($this->dir)))->put('persisted', 'yes', 60);

        $second = new CacheManager(new FileStore($this->dir));
        $this->assertSame('yes', $second->get('persisted'));
    }
}
