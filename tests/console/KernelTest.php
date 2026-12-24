<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use Exora\Console\Command;
use Exora\Console\Kernel;
use Exora\Core\Application;
use Exora\Core\DefaultProviders;
use Exora\Http\Route;
use Exora\Http\Router\Router;
use PHPUnit\Framework\TestCase;

class KernelTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::setInstance(null);
    }

    public function test_every_shipped_command_and_provider_is_registered(): void
    {
        $root = dirname(__DIR__, 2);
        $console = (new Kernel(new Application($root . '/skeleton')))->console();
        $classes = array_map(static fn (Command $c): string => $c::class, array_values($console->commands()));

        foreach (glob($root . '/packages/*/src/Commands/*Command.php') ?: [] as $file) {
            $name = basename($file, '.php');

            // Abstract base, and the global installer that runs outside a project.
            if (in_array($name, ['DatabaseCommand', 'GeneratorCommand', 'LangCommand', 'NewCommand', 'VibeCommand'], true)) {
                continue;
            }

            $this->assertNotEmpty(preg_grep('/\\\\' . $name . '$/', $classes), $name);
        }

        $providers = array_map(static fn (string $f): string => basename($f, '.php'), glob($root . '/packages/*/src/*ServiceProvider.php') ?: []);
        $defaults = array_map(static fn (string $c): string => substr((string) strrchr($c, '\\'), 1), DefaultProviders::all());
        sort($defaults);
        $expected = array_values(array_diff($providers, ['ServiceProvider']));
        sort($expected);
        $this->assertSame($expected, $defaults);
    }

    public function test_providers_are_only_registered_once(): void
    {
        $app = new Application(sys_get_temp_dir());
        $app->registerProviders(DefaultProviders::all());
        $app->registerProviders(DefaultProviders::all());

        $this->assertSame(DefaultProviders::all(), $app->getRegisteredProviders());
    }

    public function test_console_loads_routes_the_way_the_web_entry_does(): void
    {
        $base = sys_get_temp_dir() . '/exora-kernel-' . uniqid();
        mkdir($base . '/routes', 0775, true);
        file_put_contents($base . '/routes/web.php', "<?php\nuse Exora\\Http\\Route;\nRoute::get('/a', fn () => 'a')->name('a');\n\$router->get('/b', fn () => 'b');\n");
        file_put_contents($base . '/routes/api.php', "<?php\nExora\\Http\\Route::post('/api/c', fn () => 'c');\n");

        try {
            $app = new Application($base);
            (new Kernel($app))->console();
            $router = $app->make(Router::class);
            $this->assertInstanceOf(Router::class, $router);

            $middleware = array_column($router->getRoutes()->toArray(), 'middleware', 'uri');
            $this->assertSame(['/a' => ['web'], '/b' => ['web'], '/api/c' => []], $middleware);
            $this->assertSame('/a', Route::url('a'));
        } finally {
            array_map('unlink', glob($base . '/routes/*') ?: []);
            rmdir($base . '/routes');
            rmdir($base);
        }
    }

    public function test_route_facade_needs_a_bound_router(): void
    {
        new Application(sys_get_temp_dir());
        $this->expectException(\RuntimeException::class);
        Route::get('/x', fn () => 'x');
    }
}
