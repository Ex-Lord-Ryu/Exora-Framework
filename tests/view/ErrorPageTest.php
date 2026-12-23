<?php

declare(strict_types=1);

namespace Exora\Tests\View;

use Exora\Core\Application;
use Exora\Core\DefaultProviders;
use Exora\Http\Exception\Handler;
use Exora\Http\Exception\HttpException;
use Exora\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The error pages shipped with the skeleton, and the translation helper.
 */
class ErrorPageTest extends TestCase
{
    private string $skeleton;

    private string $compiled;

    protected function setUp(): void
    {
        $this->skeleton = dirname(__DIR__, 2) . '/skeleton';
        $this->compiled = sys_get_temp_dir() . '/exora-pages-' . uniqid();
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);
        array_map('unlink', glob($this->compiled . '/*') ?: []);
        @rmdir($this->compiled);
    }

    /**
     * @return array<int, array{0: int, 1: string}>
     */
    public static function statuses(): array
    {
        return [
            '403' => [403, 'Anda tidak punya akses'],
            '404' => [404, 'Halaman tidak ditemukan'],
            '419' => [419, 'Halaman sudah kedaluwarsa'],
            '429' => [429, 'Terlalu banyak percobaan'],
            '500' => [500, 'Ada masalah di server'],
        ];
    }

    #[DataProvider('statuses')]
    public function test_error_pages_render_without_leaking_details(int $status, string $heading): void
    {
        $this->app('id');
        $response = (new Handler())->render(Request::create('/x'), new HttpException($status, 'rahasia-internal'));
        $html = (string) $response->getBody();

        $this->assertSame($status, $response->getStatusCode());
        $this->assertStringContainsString($heading, $html);
        $this->assertStringContainsString('<html lang="id">', $html);
        $this->assertStringContainsString('/css/app.css', $html);
        $this->assertStringNotContainsString('rahasia-internal', $html);
    }

    public function test_english_locale_and_debug_output(): void
    {
        $this->app('en');
        $html = (string) (new Handler())->render(Request::create('/x'), new HttpException(404))->getBody();
        $this->assertStringContainsString('Page not found', $html);
        $this->assertStringContainsString('<html lang="en">', $html);

        // While debugging, a server error still shows where it happened.
        $html = (string) (new Handler(debug: true))->render(Request::create('/x'), new \RuntimeException('boom-detail'))->getBody();
        $this->assertStringContainsString('boom-detail', $html);
    }

    public function test_every_translated_string_in_the_skeleton_has_english(): void
    {
        $english = require $this->skeleton . '/lang/en.php';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->skeleton . '/resources/views', \FilesystemIterator::SKIP_DOTS));
        $found = 0;

        foreach ($files as $file) {
            preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents((string) $file), $matches);

            foreach ($matches[1] as $key) {
                $this->assertArrayHasKey(stripslashes($key), $english, (string) $file);
                $found++;
            }
        }

        $this->assertGreaterThan(10, $found);
    }

    public function test_translation_falls_back_to_the_key_and_replaces_placeholders(): void
    {
        $this->app('fr');
        $this->assertSame('Halo Budi', __('Halo :name', ['name' => 'Budi']));
    }

    private function app(string $locale): void
    {
        $app = new Application($this->skeleton);
        $app->instance('config', new \Exora\Core\Config\Repository([
            'app' => ['name' => 'Toko', 'locale' => $locale],
            'session' => ['driver' => 'array'],
            'view' => ['path' => $this->skeleton . '/resources/views', 'compiled' => $this->compiled],
        ]));
        $app->registerProviders(DefaultProviders::all());
    }
}
