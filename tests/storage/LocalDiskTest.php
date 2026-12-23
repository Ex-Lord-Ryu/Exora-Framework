<?php

declare(strict_types=1);

namespace Exora\Tests\Storage;

use Exora\Core\Application;
use Exora\Http\Message\UploadedFile;
use Exora\Storage\StorageException;
use Exora\Storage\StorageManager;
use Exora\Storage\StorageServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LocalDiskTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-storage-' . uniqid();
        mkdir($this->base, 0775, true);
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($this->base);
    }

    public function test_default_disks_live_under_storage_and_only_public_has_urls(): void
    {
        $storage = $this->storage();
        $storage->disk()->put('docs/a.txt', 'hello');
        $storage->disk('public')->put('b.txt', 'world');

        $this->assertFileExists($this->base . '/storage/app/private/docs/a.txt');
        $this->assertFileExists($this->base . '/storage/app/public/b.txt');
        $this->assertSame('hello', $storage->disk()->get('docs/a.txt'));
        $this->assertSame(5, $storage->disk()->size('docs/a.txt'));
        $this->assertNull($storage->disk()->get('missing'));
        $this->assertSame('/storage/b.txt', $storage->disk('public')->url('b.txt'));
        $this->assertTrue($storage->disk()->delete('docs/a.txt'));
        $this->assertFalse($storage->disk()->exists('docs/a.txt'));

        $this->expectException(StorageException::class);
        $storage->disk()->url('docs/a.txt');
    }

    #[DataProvider('unsafePaths')]
    public function test_paths_cannot_leave_the_disk(string $path): void
    {
        $this->expectException(StorageException::class);
        $this->storage()->disk()->put($path, 'x');
    }

    /**
     * @return list<array{0: string}>
     */
    public static function unsafePaths(): array
    {
        return [['../x'], ['a/../../x'], ['..\\x'], ['/etc/x'], ['C:/x'], ["a\0b"], [''], ['.']];
    }

    public function test_uploads_get_a_random_name_and_an_extension_from_their_content(): void
    {
        $tmp = $this->base . '/upload.tmp';
        file_put_contents($tmp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $file = new UploadedFile($tmp, '../../evil.html', 'text/html', (int) filesize($tmp));
        $disk = $this->storage()->disk();

        $path = $disk->putFile('avatars', $file);

        $this->assertMatchesRegularExpression('#^avatars/[a-f0-9]{40}\.png$#', $path);
        $this->assertSame('image/png', $disk->mimeType($path));
        $this->assertNotSame($path, $disk->putFile('avatars', $file));
    }

    public function test_failed_uploads_are_refused(): void
    {
        $this->expectException(StorageException::class);
        $this->storage()->disk()->putFile('avatars', new UploadedFile(null, 'a.png', 'image/png', 0, UPLOAD_ERR_INI_SIZE));
    }

    private function storage(): StorageManager
    {
        $app = new Application($this->base);
        $app->registerProviders(StorageServiceProvider::class);
        $storage = $app->make(StorageManager::class);
        $this->assertInstanceOf(StorageManager::class, $storage);

        return $storage;
    }
}
