<?php

declare(strict_types=1);

namespace Exora\Tests\Storage;

use Exora\Http\Client\Http;
use Exora\Storage\S3Disk;
use Exora\Storage\SignatureV4;
use Exora\Storage\StorageException;
use PHPUnit\Framework\TestCase;

class S3DiskTest extends TestCase
{
    protected function tearDown(): void
    {
        Http::reset();
    }

    /**
     * The worked examples of Amazon's "Signature Calculations for the
     * Authorization Header" and "Query Parameters" pages for S3.
     */
    public function test_signatures_match_amazons_examples(): void
    {
        $signer = new SignatureV4('AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', 'us-east-1');
        $time = gmmktime(0, 0, 0, 5, 24, 2013);
        $this->assertIsInt($time);
        $host = 'https://examplebucket.s3.amazonaws.com';

        $signed = $signer->sign('GET', $host . '/test.txt', '', ['range' => 'bytes=0-9'], $time);
        $this->assertStringEndsWith('Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41', $signed['Authorization']);

        $signed = $signer->sign('PUT', $host . '/test%24file.text', 'Welcome to Amazon S3.', [
            'date' => 'Fri, 24 May 2013 00:00:00 GMT',
            'x-amz-storage-class' => 'REDUCED_REDUNDANCY',
        ], $time);
        $this->assertStringEndsWith('Signature=98ad721746da40c64f1a55b78f14c238d841ea1380cd77a1b5971af0ece108bd', $signed['Authorization']);

        $signed = $signer->sign('GET', $host . '/?lifecycle', '', [], $time);
        $this->assertStringEndsWith('Signature=fea454ca298b7da1c68078a5d1bdbfbbe0d65c699e0f91ac7a200a0136783543', $signed['Authorization']);

        $this->assertStringEndsWith(
            'X-Amz-Signature=aeeed9bbccd4d02ee5c0109b86d86835f995330da4c265957d157751f604d404',
            $signer->presign($host . '/test.txt', 86400, $time),
        );
    }

    public function test_addresses_of_amazon_and_of_other_services(): void
    {
        $amazon = new S3Disk('k', 's', 'photos', 'ap-southeast-1', url: 'https://cdn.test/', prefix: 'app');
        $this->assertStringStartsWith('https://photos.s3.ap-southeast-1.amazonaws.com/app/a%20b/c%23.jpg?', $amazon->temporaryUrl('a b/c#.jpg'));
        $this->assertSame('https://cdn.test/app/a%20b.jpg', $amazon->url('a b.jpg'));

        $other = new S3Disk('k', 's', 'photos', endpoint: 'http://127.0.0.1:9000/');
        $this->assertStringStartsWith('http://127.0.0.1:9000/photos/x.txt?', $other->temporaryUrl('x.txt'));
        $this->expectException(StorageException::class);
        $other->url('x.txt');
    }

    public function test_the_disk_is_built_from_the_configuration(): void
    {
        $app = new \Exora\Core\Application(sys_get_temp_dir());
        $app->instance('config', new \Exora\Core\Config\Repository(['filesystems' => ['default' => 's3', 'disks' => ['s3' => [
            'driver' => 's3', 'key' => 'k', 'secret' => 's', 'bucket' => 'b', 'region' => '', 'endpoint' => '',
            'path_style' => true, 'url' => null, 'prefix' => '',
        ]]]]));

        $disk = (new \Exora\Storage\StorageManager($app))->disk();
        \Exora\Core\Application::setInstance(null);

        $this->assertInstanceOf(S3Disk::class, $disk);
        $this->assertStringStartsWith('https://s3.us-east-1.amazonaws.com/b/x?', $disk->temporaryUrl('x'));
    }

    public function test_paths_cannot_leave_the_prefix(): void
    {
        $fake = Http::fake();
        $disk = new S3Disk('k', 's', 'b', prefix: 'tenant-1');

        foreach (['../x', 'a/../../x', 'a/./b', '/x', '..\\x', '', "a\0b"] as $path) {
            try {
                $disk->get($path);
                $this->fail($path);
            } catch (StorageException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame([], $fake->sent());
    }

    public function test_requests_and_answers(): void
    {
        $fake = Http::fake([
            '*/b/missing' => 404,
            '*/b/denied' => new \Exora\Http\Client\Response(403, '<Error><Code>AccessDenied</Code><Message>secret detail</Message></Error>'),
            '*/b/*' => 'body',
        ]);
        $disk = new S3Disk('k', 's', 'b', endpoint: 'https://s3.test');

        $this->assertNull($disk->get('missing'));
        $this->assertFalse($disk->delete('missing'));
        $this->assertSame('body', $disk->get('file'));
        $disk->put('page.html', '<script>');
        $sent = $fake->sent()[3];
        $this->assertSame(['PUT', 'application/octet-stream', '<script>'], [$sent['method'], $sent['headers']['content-type'], $sent['body']]);

        try {
            $disk->get('denied');
            $this->fail('No error.');
        } catch (StorageException $e) {
            $this->assertStringContainsString('403 AccessDenied', $e->getMessage());
            $this->assertStringNotContainsString('secret detail', $e->getMessage());
        }
    }
}
