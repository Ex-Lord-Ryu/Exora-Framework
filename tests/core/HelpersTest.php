<?php

declare(strict_types=1);

namespace Exora\Tests\Core;

use Exora\Core\Application;
use Exora\Core\Config\Repository;
use Exora\Core\Crypto\Encrypter;
use Exora\Http\Exception\HttpException;
use PHPUnit\Framework\TestCase;

class HelpersTest extends TestCase
{
    protected function setUp(): void
    {
        $app = new Application(dirname(__DIR__, 2) . '/skeleton');
        $app->instance('config', new Repository(['app' => ['url' => 'https://cars.test/', 'key' => 'base64:' . Encrypter::generateKey()]]));
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
    }

    public function test_values(): void
    {
        $data = ['cars' => [['name' => 'Brio'], ['name' => 'Jazz']]];
        $this->assertSame(['Brio', 'Jazz'], data_get($data, 'cars.*.name'));
        $this->assertSame('none', data_get($data, 'cars.5.name', 'none'));
        $this->assertNull(optional(null)->name);
        $this->assertSame(2, tap(2, static fn () => null));
        $this->assertSame(3, retry(3, static fn (int $attempt): int => $attempt < 3 ? throw new \RuntimeException() : $attempt));
        $this->assertSame(['a' => 1], decrypt(encrypt(['a' => 1])));
    }

    public function test_plurals(): void
    {
        $line = '{0} no cars|{1} one car|[2,*] :count cars';
        $this->assertSame(['no cars', 'one car', '5 cars'], [trans_choice($line, 0), trans_choice($line, 1), trans_choice($line, 5)]);
        $this->assertSame(['one car', '2 cars'], [trans_choice('one car|:count cars', 1), trans_choice('one car|:count cars', 2)]);
        $this->assertSame('3 mobil', trans_choice(':count mobil', 3));
    }

    public function test_addresses_and_abort(): void
    {
        $this->assertSame('https://cars.test/a/b', url('a/b'));
        $this->assertStringStartsWith('/css/app.css?v=', asset('css/app.css'));
        $this->assertSame('/nothing.js', asset('/nothing.js'));
        $this->assertSame('<input type="hidden" name="_method" value="PUT">', method_field('put')->toHtml());

        abort_if(false, 403);
        $this->expectException(HttpException::class);
        abort_unless(false, 403);
    }
}
