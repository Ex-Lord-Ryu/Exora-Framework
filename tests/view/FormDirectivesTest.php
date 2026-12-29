<?php

declare(strict_types=1);

namespace Exora\Tests\View;

use Exora\View\Compiler;
use Exora\View\ViewFactory;
use PHPUnit\Framework\TestCase;

class FormDirectivesTest extends TestCase
{
    private string $base = '';

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/exora-view-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/components', 0777, true);
        mkdir($this->base . '/cache');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->base . '/{,*/}*.php', GLOB_BRACE) ?: [] as $file) {
            unlink($file);
        }

        @rmdir($this->base . '/components');
        @rmdir($this->base . '/cache');
        @rmdir($this->base);
    }

    public function test_attributes_once_and_component_tags(): void
    {
        file_put_contents($this->base . '/components/box.exo.php', '<div class="{{ $type }}" data-n="{{ $itemCount ?? 0 }}">{!! $slot ?? \'\' !!}</div>');
        file_put_contents($this->base . '/page.exo.php', '<input @checked($on) @disabled(false)>'
            . '@foreach([1, 2] as $i) @once<style></style>@endonce @endforeach'
            . '<x-box type="a" :item-count="1 + 2"><x-box type="inner" /> {{ $on ? "yes" : "no" }}</x-box> info@once.com');

        $html = (new ViewFactory($this->base, $this->base . '/cache', new Compiler()))->make('page', ['on' => true])->render();

        $this->assertStringContainsString('<input checked >', $html);
        $this->assertSame(1, substr_count($html, '<style></style>'));
        $this->assertStringContainsString('<div class="a" data-n="3"><div class="inner" data-n="0"></div> yes</div>', $html);
        $this->assertStringContainsString('info@once.com', $html);
    }
}
