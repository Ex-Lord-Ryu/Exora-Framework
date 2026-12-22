<?php

declare(strict_types=1);

namespace Exora\Tests\Core;

use Exora\Core\Application;
use Exora\Core\ServiceProvider;
use Exora\Core\Support\Collection;
use PHPUnit\Framework\TestCase;

class TestServiceProvider extends ServiceProvider
{
    /** @var list<string> */
    public static array $log = [];

    public function register(): void
    {
        self::$log[] = 'register';
        $this->app->singleton('test.service', fn (): \stdClass => (object) ['name' => 'provided']);
    }

    public function boot(): void
    {
        self::$log[] = 'boot';
    }
}

class ApplicationTest extends TestCase
{
    protected function tearDown(): void
    {
        TestServiceProvider::$log = [];
        Application::setInstance(null);
        \Exora\Core\Env\Dotenv::clear();
    }

    public function test_bootstrap_loads_env_config_and_providers(): void
    {
        $base = sys_get_temp_dir() . '/exora-app-' . uniqid();
        mkdir($base . '/config', 0775, true);
        file_put_contents($base . '/.env', "APP_NAME=Exora\nAPP_ENV=local\nAPP_DEBUG=true\n");
        file_put_contents($base . '/config/app.php', "<?php return ['name' => env('APP_NAME', 'Exora'), 'env' => env('APP_ENV'), 'debug' => (bool) env('APP_DEBUG')];");

        $app = new Application($base, [TestServiceProvider::class]);
        $app->bootstrap();

        $this->assertTrue($app->isBootstrapped());
        $this->assertSame('Exora', config('app.name'));
        $this->assertSame('local', $app->environment());
        $this->assertTrue($app->isLocal());
        $this->assertTrue($app->isDebug());
        $this->assertSame(['register', 'boot'], TestServiceProvider::$log);
        $this->assertSame('provided', $app->make('test.service')->name);
        $this->assertSame($app, app());

        unlink($base . '/.env');
        unlink($base . '/config/app.php');
        rmdir($base . '/config');
        rmdir($base);
    }

    public function test_bootstrap_is_idempotent(): void
    {
        $app = new Application(sys_get_temp_dir(), [TestServiceProvider::class]);
        $app->bootstrap();
        $app->bootstrap();

        $this->assertSame(['register', 'boot'], TestServiceProvider::$log);
    }

    public function test_defaults_to_production_and_not_debug(): void
    {
        $base = sys_get_temp_dir() . '/exora-app-empty-' . uniqid();
        mkdir($base, 0775, true);

        $app = new Application($base);
        $app->bootstrap();

        $this->assertSame('production', $app->environment());
        $this->assertTrue($app->isProduction());
        $this->assertFalse($app->isDebug());

        rmdir($base);
    }

    public function test_helpers_value_and_collect(): void
    {
        $this->assertSame(5, value(fn (): int => 5));
        $this->assertSame('plain', value('plain'));
        $this->assertInstanceOf(Collection::class, collect([1, 2]));
    }
}
