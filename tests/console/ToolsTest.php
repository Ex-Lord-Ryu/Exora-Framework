<?php

declare(strict_types=1);

namespace Exora\Tests\Console;

use Exora\Console\Command;
use Exora\Console\Commands\DbBackupCommand;
use Exora\Console\Commands\RouteCacheCommand;
use Exora\Console\Commands\RouteClearCommand;
use Exora\Console\Commands\TinkerCommand;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Core\DefaultProviders;
use Exora\Core\Support\Date;
use Exora\Database\Backup;
use Exora\Database\Connection;
use Exora\Database\DatabaseException;
use Exora\Database\DB;
use Exora\Database\Schema;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\RouteCache;
use Exora\Http\Router\Router;
use PHPUnit\Framework\TestCase;

class ToolsTest extends TestCase
{
    private string $base;

    private string $timezone;

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        $this->base = sys_get_temp_dir() . '/exora-tools-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/config', 0777, true);
        mkdir($this->base . '/bootstrap');
        file_put_contents($this->base . '/bootstrap/http.php', '<?php // $router->load()');
        file_put_contents($this->base . '/config/database.php', "<?php\n\nreturn ['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => dirname(__DIR__) . '/db.sqlite']]];\n");
        file_put_contents($this->base . '/config/app.php', "<?php\n\nreturn ['env' => 'testing', 'locale' => 'id', 'timezone' => 'Asia/Jakarta'];\n");
    }

    protected function tearDown(): void
    {
        DB::setManager(null);
        Schema::setManager(null);
        \Exora\Database\Orm\Model::setConnectionResolver(null);
        Application::setInstance(null);
        date_default_timezone_set($this->timezone);
        gc_collect_cycles();
        $this->delete($this->base);
    }

    public function test_dates_follow_the_language_and_the_timezone(): void
    {
        $app = $this->boot();
        $this->assertSame('Asia/Jakarta', now()->getTimezone()->getName());
        $date = Date::parse('2026-01-31 08:05');

        $this->assertSame('Sabtu, 31 Januari 2026', $date->translate('l, j F Y'));
        $this->assertSame('Sab 31 Jan l', $date->translate('D j M \\l'));
        $this->assertSame('2026-02-28 08:05', $date->addMonths(1)->format('Y-m-d H:i'));
        $this->assertSame('2025-11-30', $date->addMonths(-2)->format('Y-m-d'));
        $this->assertSame('2026-02-02', $date->addDays(2)->format('Y-m-d'));
        $this->assertSame('2026-01-31', $date->format('Y-m-d'), 'A date never changes.');
        $this->assertSame('2026-01-01 00:00:00', $date->startOfMonth()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-31 23:59:59', $date->endOfMonth()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-01 07:00', Date::parse(1767225600)->format('Y-m-d H:i'));

        $from = Date::parse('2026-01-31 10:05');
        $this->assertSame('2 jam yang lalu', $date->ago($from));
        $this->assertSame('1 hari lagi', $from->addDays(1)->ago($from));
        $this->assertSame('baru saja', $from->ago($from));

        $config = $app->make('config');
        $this->assertInstanceOf(\Exora\Core\Config\Repository::class, $config);
        $config->set('app.locale', 'en');
        $this->assertSame('31 January 2026', $date->translate());
        $this->assertSame('2 hours ago', $date->ago($from));
        $this->assertSame('in 1 day', $from->addDays(1)->ago($from));
    }

    public function test_cached_routes_answer_without_the_route_files(): void
    {
        $app = $this->boot();
        $router = new Router();
        $app->instance(Router::class, $router);
        $router->group(['prefix' => 'api', 'name' => 'api.', 'middleware' => ['web']], function () use ($router): void {
            $router->get('/things/{id}', [Things::class, 'show'])->where('id', '[0-9]+')->name('show');
        });

        [$code, $output] = $this->command(new RouteCacheCommand());
        $this->assertSame(0, $code, $output);

        $cached = new Router();
        $cached->load(RouteCache::path($this->base), function (): void {
            $this->fail('The route files were read although there is a cache.');
        });
        $route = $cached->getRoutes()->getByName('api.show');
        $this->assertSame(['web'], $route->getMiddleware());
        $this->assertSame('/api/things/7', $cached->url('api.show', ['id' => 7]));
        $app->instance(Router::class, $cached);
        $kernel = new HttpKernel($app, $cached);
        $kernel->middlewareGroup('web', []);
        $this->assertSame('{"id":7}', (string) $kernel->handle(Request::create('/api/things/7'))->getBody());
        $this->assertSame(404, $kernel->handle(Request::create('/api/things/x'))->getStatusCode());

        $this->assertSame(0, $this->command(new RouteClearCommand())[0]);
        $this->assertFileDoesNotExist(RouteCache::path($this->base));
    }

    public function test_closure_routes_and_an_old_bootstrap_are_not_cached(): void
    {
        $app = $this->boot();
        $router = new Router();
        $app->instance(Router::class, $router);
        $router->get('/closure', fn () => 'x');

        [$code, $output] = $this->command(new RouteCacheCommand());
        $this->assertSame(1, $code);
        $this->assertStringContainsString('/closure', $output);

        file_put_contents($this->base . '/bootstrap/http.php', '<?php // old');
        $this->assertSame(1, $this->command(new RouteCacheCommand())[0]);
        $this->assertFileDoesNotExist(RouteCache::path($this->base));
    }

    public function test_sqlite_is_backed_up_and_only_old_backups_are_removed(): void
    {
        $this->boot();
        DB::statement('create table notes (title text)');
        DB::table('notes')->insert(['title' => 'kept']);
        $folder = $this->base . '/storage/backups';
        mkdir($folder, 0777, true);
        file_put_contents($folder . '/sqlite-20200101-000000.sqlite', 'old');
        file_put_contents($folder . '/mine.sqlite', 'not from this command');

        [$code, $output] = $this->command(new DbBackupCommand(), '--keep=1');
        $this->assertSame(0, $code, $output);

        $files = array_map('basename', glob($folder . '/*.sqlite') ?: []);
        $this->assertCount(2, $files);
        $this->assertContains('mine.sqlite', $files);
        $this->assertNotContains('sqlite-20200101-000000.sqlite', $files);
        $this->assertSame("*\n", file_get_contents($folder . '/.gitignore'));
        $copy = array_values(array_diff($files, ['mine.sqlite']))[0];
        $pdo = new \PDO('sqlite:' . $folder . '/' . $copy);
        $statement = $pdo->query('select title from notes');
        $this->assertNotFalse($statement);
        $this->assertSame('kept', $statement->fetchColumn());
        unset($statement, $pdo);

        $this->expectException(DatabaseException::class);
        (new Backup(DB::connection()))->to($folder . '/mine.sqlite');
    }

    public function test_mysql_and_postgresql_are_dumped_or_say_why_not(): void
    {
        $file = $this->base . '/out.sql';

        try {
            (new Backup(new Connection(['driver' => 'mysql', 'database' => 'x'], 'x'), $this->base . '/no-such-program'))->to($file);
            $this->fail('A missing program was accepted.');
        } catch (DatabaseException $e) {
            $this->assertStringContainsString('no-such-program', $e->getMessage());
        }

        // PHP refuses the arguments, so this stands for a dump that fails.
        try {
            (new Backup(new Connection(['driver' => 'pgsql', 'database' => 'x'], 'x'), PHP_BINARY))->to($file);
            $this->fail('A failed dump was accepted.');
        } catch (DatabaseException $e) {
            $this->assertStringContainsString('dump failed', $e->getMessage());
        }

        $this->assertFileDoesNotExist($file);
        $this->assertFileDoesNotExist($file . '.part');
    }

    public function test_tinker_keeps_variables_and_survives_errors(): void
    {
        $this->boot();
        $input = fopen('php://memory', 'r+b');
        $this->assertNotFalse($input);
        fwrite($input, "\$a = 2\n\$a * 21;\nfunction_exists('now')\nforeach ([1, 2] as \$n) {\n    echo \$n;\n}\nnope(\nnope)\nuse Exora\\Core\\Support\\Date\nDate::parse('2026-03-05')->translate()\nexit\n");
        rewind($input);

        [$code, $output] = $this->command(new TinkerCommand($input));

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('= 42', $output);
        $this->assertStringContainsString('= true', $output);
        $this->assertStringContainsString('12', $output);
        $this->assertStringContainsString('Error: ', $output);
        $this->assertStringContainsString('= "5 Maret 2026"', $output);
    }

    public function test_tinker_in_production_must_be_forced(): void
    {
        file_put_contents($this->base . '/config/app.php', "<?php\n\nreturn ['env' => 'production'];\n");
        $this->boot();

        $this->assertSame(1, $this->command(new TinkerCommand(), '--execute=1 + 1')[0]);
        [$code, $output] = $this->command(new TinkerCommand(), '--execute=1 + 1', '--force');
        $this->assertSame(0, $code);
        $this->assertStringContainsString('= 2', $output);
    }

    private function boot(): Application
    {
        $app = new Application($this->base);
        $app->registerProviders(DefaultProviders::all());
        $app->bootstrap();

        return $app;
    }

    /**
     * @return array{int, string}
     */
    private function command(Command $command, string ...$arguments): array
    {
        $stream = fopen('php://memory', 'r+b');
        $this->assertNotFalse($stream);
        $code = $command->handle(new Input(array_values(['exora', ...$arguments])), new Output($stream));
        rewind($stream);

        return [$code, (string) stream_get_contents($stream)];
    }

    private function delete(string $path): void
    {
        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            is_dir("$path/$item") ? $this->delete("$path/$item") : unlink("$path/$item");
        }

        rmdir($path);
    }
}

class Things
{
    /**
     * @return array<string, int>
     */
    public function show(int $id): array
    {
        return ['id' => $id];
    }
}
