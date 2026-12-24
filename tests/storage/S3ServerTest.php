<?php

declare(strict_types=1);

namespace Exora\Tests\Storage;

use Exora\Http\Client\Http;
use Exora\Storage\S3Disk;
use Exora\Storage\StorageException;
use PHPUnit\Framework\TestCase;

/**
 * Over real HTTP: against fake-s3.php, or against a real service named by
 * EXORA_TEST_S3, for example
 * {"endpoint":"http://127.0.0.1:9000","key":"...","secret":"...","bucket":"exora-test"}.
 * The bucket must exist. Only files under a folder of this run are touched.
 */
class S3ServerTest extends TestCase
{
    /** @var resource|null */
    private $server = null;

    private string $folder = '';

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            proc_terminate($this->server);
            proc_close($this->server);
            array_map(unlink(...), glob($this->folder . '/*') ?: []);
            rmdir($this->folder);
        }
    }

    public function test_a_file_is_stored_read_linked_and_removed(): void
    {
        $config = json_decode((string) getenv('EXORA_TEST_S3'), true);
        $config = is_array($config) ? $config : $this->fakeServer();

        $make = static fn (string $secret): S3Disk => new S3Disk(
            (string) $config['key'],
            $secret,
            (string) $config['bucket'],
            (string) ($config['region'] ?? 'us-east-1'),
            (string) ($config['endpoint'] ?? ''),
            prefix: 'exora-test-' . bin2hex(random_bytes(6)),
        );
        $disk = $make((string) $config['secret']);
        $path = 'folder one/a+b (1) é.txt';
        $contents = "halo\0\xff\r\n" . str_repeat('x', 100000);

        try {
            $this->assertFalse($disk->exists($path));
            $disk->put($path, $contents);
            $this->assertSame($contents, $disk->get($path));
            $this->assertSame(strlen($contents), $disk->size($path));
            $this->assertStringStartsWith('text/plain', (string) $disk->mimeType($path));
            $this->assertSame($contents, Http::get($disk->temporaryUrl($path, 60))->body());
            $this->assertSame(403, Http::get((string) strtok($disk->temporaryUrl($path), '?'))->status(), 'The bucket is readable by anyone.');
            $this->assertTrue($disk->delete($path));
        } finally {
            $disk->delete($path);
        }

        $this->assertNull($disk->get($path));

        $this->expectException(StorageException::class);
        $make('wrong-secret')->put('x.txt', 'x');
    }

    /**
     * @return array<string, string>
     */
    private function fakeServer(): array
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertNotFalse($socket);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        $this->folder = sys_get_temp_dir() . '/exora-s3-' . bin2hex(random_bytes(6));
        mkdir($this->folder);
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $server = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__ . '/fake-s3.php'],
            [1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
            $pipes,
            null,
            ['EXORA_FAKE_S3' => $this->folder] + getenv(),
        );
        $this->assertNotFalse($server);
        $this->server = $server;

        for ($i = 0; $i < 100; $i++) {
            $connection = @fsockopen('127.0.0.1', $port);

            if ($connection !== false) {
                fclose($connection);
                break;
            }

            usleep(50000);
        }

        return ['endpoint' => "http://127.0.0.1:{$port}", 'key' => 'test-key', 'secret' => 'test-secret', 'bucket' => 'exora-test'];
    }
}
