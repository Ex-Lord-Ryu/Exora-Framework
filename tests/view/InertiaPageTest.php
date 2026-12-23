<?php

declare(strict_types=1);

namespace Exora\Tests\View;

use Exora\Core\Application;
use Exora\Core\Config\Repository;
use Exora\View\HtmlString;
use Exora\View\Inertia\Page;
use Exora\View\ViewServiceProvider;
use PHPUnit\Framework\TestCase;

class InertiaPageTest extends TestCase
{
    protected string $root;

    protected Application $app;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/exora-inertia-' . uniqid();
        mkdir($this->root . '/resources/views', 0775, true);
        mkdir($this->root . '/storage/views', 0775, true);

        file_put_contents($this->root . '/resources/views/app.exo.php', '<!doctype html><html><head><title>{{ $title }}</title></head><body><div id="{{ $rootId }}"></div><script id="exora-page" type="application/json">{!! $page !!}</script></body></html>');

        $this->app = new Application($this->root);
        $this->app->instance('config', new Repository([
            'app' => ['env' => 'testing', 'debug' => true],
            'view' => ['path' => $this->root . '/resources/views', 'compiled' => $this->root . '/storage/views'],
        ]));
        $this->app->registerProviders(ViewServiceProvider::class);
        $this->app->bootstrap();
    }

    protected function tearDown(): void
    {
        Application::setInstance(null);

        foreach (glob($this->root . '/storage/views/*') ?: [] as $file) {
            @unlink($file);
        }

        @unlink($this->root . '/resources/views/app.exo.php');
        @rmdir($this->root . '/storage/views');
        @rmdir($this->root . '/storage');
        @rmdir($this->root . '/resources/views');
        @rmdir($this->root . '/resources');
        @rmdir($this->root);
    }

    public function test_render_embeds_page_payload_script(): void
    {
        $views = $this->app->make(\Exora\View\ViewFactory::class);
        $this->assertInstanceOf(\Exora\View\ViewFactory::class, $views);
        $page = new Page($views);

        $html = $page->render('Products/Index', ['items' => [['id' => 1, 'name' => 'Keyboard']]], ['title' => 'Products'])->toHtml();

        $this->assertStringContainsString('<title>Products</title>', $html);
        $this->assertStringContainsString('<div id="app"></div>', $html);
        $this->assertStringContainsString('<script id="exora-page" type="application/json">', $html);
        $this->assertStringContainsString('"component":"Products\\/Index"', $html);
        $this->assertStringContainsString('"name":"Keyboard"', $html);
    }

    public function test_payload_escapes_html_sensitive_characters(): void
    {
        $views = $this->app->make(\Exora\View\ViewFactory::class);
        $this->assertInstanceOf(\Exora\View\ViewFactory::class, $views);
        $page = new Page($views);

        $json = $page->payload('Xss', ['html' => '</script><script>alert(1)</script>']);

        $this->assertStringNotContainsString('</script>', $json);
        $this->assertStringContainsString('\\u003C\\/script', $json);
        $this->assertIsArray(json_decode($json, true));
    }

    public function test_navigation_payload_only_when_header_true(): void
    {
        $views = $this->app->make(\Exora\View\ViewFactory::class);
        $this->assertInstanceOf(\Exora\View\ViewFactory::class, $views);
        $page = new Page($views);

        $this->assertNull($page->navigationPayload('', 'Home'));
        $this->assertNull($page->navigationPayload('false', 'Home'));

        $payload = $page->navigationPayload('true', 'Products/Show', ['id' => 7], '/products/7', '1.0');
        $this->assertSame('Products/Show', $payload['component'] ?? null);
        $this->assertSame('/products/7', $payload['url'] ?? null);
        $this->assertSame('1.0', $payload['version'] ?? null);
    }

    public function test_inertia_helper_returns_html_for_normal_request(): void
    {
        $_SERVER['REQUEST_URI'] = '/products';

        $result = inertia('Products/Index', ['items' => []]);

        $this->assertInstanceOf(HtmlString::class, $result);
        $this->assertStringContainsString('"component":"Products\\/Index"', $result->toHtml());

        unset($_SERVER['REQUEST_URI']);
    }
}
