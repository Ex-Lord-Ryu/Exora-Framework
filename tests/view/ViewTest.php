<?php

declare(strict_types=1);

namespace Exora\Tests\View;

use Exora\View\Compiler;
use Exora\View\ViewException;
use Exora\View\ViewFactory;
use Exora\View\ViewNotFoundException;
use PHPUnit\Framework\TestCase;

class ViewTest extends TestCase
{
    protected string $root;

    protected ViewFactory $factory;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/exora-view-' . uniqid();
        mkdir($this->root . '/views', 0775, true);
        mkdir($this->root . '/cache', 0775, true);
        $this->factory = new ViewFactory($this->root . '/views', $this->root . '/cache');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    protected function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($dir);
    }

    protected function template(string $name, string $content): void
    {
        $path = $this->root . '/views/' . str_replace('.', '/', $name) . '.exo.php';
        $dir = dirname($path);

        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        file_put_contents($path, $content);
    }

    public function test_escaped_and_raw_echoes(): void
    {
        $this->template('hello', '<h1>Hello {{ $name }}</h1><p>{!! $raw !!}</p>');

        $html = $this->factory->make('hello', ['name' => '<script>alert(1)</script>', 'raw' => '<b>bold</b>'])->render();

        $this->assertSame('<h1>Hello &lt;script&gt;alert(1)&lt;/script&gt;</h1><p><b>bold</b></p>', $html);
    }

    public function test_echo_with_array_access_and_null(): void
    {
        $this->template('user', '{{ $user["name"] }}|{{ $missing ?? "default" }}|{{ $nothing }}');

        $html = $this->factory->make('user', ['user' => ['name' => 'Alice'], 'nothing' => null])->render();

        $this->assertSame('Alice|default|', $html);
    }

    public function test_conditionals(): void
    {
        $this->template('cond', '@if($age >= 18)adult@elseif($age >= 13)teen@else child@endif @unless($admin)guest@endunless @isset($name)[{{ $name }}]@endisset @empty($items)none@endempty');

        $this->assertSame('adult guest [Bob] none', $this->factory->make('cond', ['age' => 20, 'admin' => false, 'name' => 'Bob', 'items' => []])->render());
        $this->assertSame('teen   ', $this->factory->make('cond', ['age' => 15, 'admin' => true, 'items' => [1]])->render());
        $this->assertSame(' child   none', $this->factory->make('cond', ['age' => 10, 'admin' => true])->render());
    }

    public function test_loops_and_forelse(): void
    {
        $this->template('loop', '@foreach($items as $item){{ $item }},@endforeach @forelse($empty as $x){{ $x }}@empty nothing@endforelse');

        $this->assertSame('a,b,  nothing', $this->factory->make('loop', ['items' => ['a', 'b'], 'empty' => []])->render());
        $this->assertSame(' xy', $this->factory->make('loop', ['items' => [], 'empty' => ['x', 'y']])->render());
    }

    public function test_layout_extends_section_and_yield(): void
    {
        $this->template('layouts.app', '<html><head><title>@yield("title", "Default")</title></head><body>@yield("content")</body></html>');
        $this->template('page', '@extends("layouts.app") @section("title", "My Page") @section("content")<p>Hello {{ $name }}</p>@endsection');

        $html = $this->factory->make('page', ['name' => 'Exora'])->render();

        $this->assertStringContainsString('<title>My Page</title>', $html);
        $this->assertStringContainsString('<p>Hello Exora</p>', $html);
    }

    public function test_section_show_and_parent(): void
    {
        $this->template('layouts.base', '<head>@section("head")<meta name="base">@show</head><main>@yield("body")</main>');
        $this->template('child', '@extends("layouts.base") @section("head")@parent<meta name="child">@endsection @section("body")Body@endsection');

        $html = $this->factory->make('child')->render();

        $this->assertStringContainsString('<meta name="base"><meta name="child">', $html);
        $this->assertStringContainsString('<main>Body</main>', $html);
    }

    public function test_include_partial_and_component(): void
    {
        $this->template('partial', '<span>{{ $label }}</span>');
        $this->template('card', '<div class="card">{{ $slot }}</div>');
        $this->template('page', '@include("partial", ["label" => "Hi"]) @component("card")<b>{{ $text }}</b>@endcomponent');

        $html = $this->factory->make('page', ['text' => 'Inside'])->render();

        $this->assertStringContainsString('<span>Hi</span>', $html);
        $this->assertStringContainsString('<div class="card"><b>Inside</b></div>', $html);
    }

    public function test_what_an_include_is_given_wins_over_the_outer_view(): void
    {
        $this->template('label', '[{{ $label }} {{ $other }}]');
        $this->template('outer', '@include("label", ["label" => "Password"])');

        $this->assertSame('[Password kept]', trim($this->factory->make('outer', ['label' => 'Google', 'other' => 'kept'])->render()));
    }

    public function test_include_if_and_stack_push(): void
    {
        $this->template('layouts.app', '<html>@stack("scripts")</html>');
        $this->template('page', '@extends("layouts.app") @push("scripts")<script>a()</script>@endpush @push("scripts")<script>b()</script>@endpush @includeIf("missing")');
        $this->template('ok', 'OK');

        $html = $this->factory->make('page')->render();
        $this->assertStringContainsString('<script>a()</script><script>b()</script>', $html);

        $this->template('page2', '@includeIf("missing")');
        $this->assertSame('', trim($this->factory->make('page2')->render()));
    }

    public function test_php_blocks_json_verbatim_and_comments(): void
    {
        $this->template('misc', '{{-- hidden --}}@php $x = 2 + 3; @endphp{{ $x }}|@json($data)|@verbatim{{ not compiled }}@endverbatim|{{ $js }}');

        $html = $this->factory->make('misc', ['data' => ['a' => '</script>'], 'js' => new \Exora\View\HtmlString('{{ ok }}')])->render();

        $this->assertStringContainsString('5|', $html);
        $this->assertStringContainsString('{"a":"\u003C\/script\u003E"}', $html);
        $this->assertStringContainsString('{{ not compiled }}', $html);
        $this->assertStringContainsString('{{ ok }}', $html);
        $this->assertStringNotContainsString('hidden', $html);
    }

    public function test_escaped_at_directive_and_mustache(): void
    {
        $this->template('esc', '@@if raw and @{{ jsVar }} and mail@example.com');

        $this->assertSame('@if raw and {{ jsVar }} and mail@example.com', $this->factory->make('esc')->render());
    }

    public function test_views_live_in_subdirectories_with_dot_notation(): void
    {
        $this->template('admin.users.index', 'Users index');
        $this->assertTrue($this->factory->exists('admin.users.index'));
        $this->assertSame('Users index', $this->factory->make('admin.users.index')->render());
    }

    public function test_missing_view_throws(): void
    {
        $this->expectException(ViewNotFoundException::class);
        $this->factory->make('nope');
    }

    public function test_compiled_cache_is_reused_and_invalidated(): void
    {
        $this->template('cached', 'v1');
        $this->assertSame('v1', $this->factory->make('cached')->render());

        $files = glob($this->root . '/cache/*.php') ?: [];
        $this->assertCount(1, $files);

        // Backdate source mtime so the cached compiled file is newer.
        $source = $this->root . '/views/cached.exo.php';
        touch($source, time() - 100);

        $this->assertSame('v1', $this->factory->make('cached')->render());
        $this->assertSame(basename($files[0]), basename($this->factory->compiledPath($source)));

        file_put_contents($source, 'v2');
        touch($source, time() + 10);

        $this->assertSame('v2', $this->factory->make('cached')->render());
    }

    public function test_custom_directive(): void
    {
        $compiler = new Compiler();
        $compiler->directive('upper', fn (string $expr): string => "<?php echo strtoupper({$expr}); ?>");

        $this->assertStringContainsString('<?php echo strtoupper($name); ?>', $compiler->compile('@upper($name)'));
    }

    public function test_unclosed_directive_throws(): void
    {
        $compiler = new Compiler();

        $this->expectException(ViewException::class);
        $compiler->compile('@if($a');
    }

    public function test_render_exception_is_wrapped(): void
    {
        $this->template('boom', '{{ $obj->missingMethod() }}');

        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('Error rendering view [boom]');
        $this->factory->make('boom', ['obj' => new \stdClass()])->render();
    }
}
