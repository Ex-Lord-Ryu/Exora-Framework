<?php

declare(strict_types=1);

namespace Exora\Tests\Core;

use Exora\Core\Config\ConfigCache;
use Exora\Core\Config\Repository;
use Exora\Core\Env\Dotenv;
use Exora\Core\Events\Dispatcher;
use Exora\Core\Support\Arr;
use Exora\Core\Support\Collection;
use Exora\Core\Support\Str;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\StoppableEventInterface;

class ConfigAndSupportTest extends TestCase
{
    protected function tearDown(): void
    {
        Dotenv::clear();
    }

    public function test_config_dot_notation_get_set_has_forget(): void
    {
        $config = new Repository(['app' => ['name' => 'Exora', 'debug' => true]]);

        $this->assertSame('Exora', $config->get('app.name'));
        $this->assertSame('fallback', $config->get('app.missing', 'fallback'));
        $this->assertTrue($config->has('app.debug'));
        $this->assertFalse($config->has('app.env'));

        $config->set('app.env', 'local');
        $this->assertSame('local', $config->get('app.env'));

        $config->forget('app.env');
        $this->assertNull($config->get('app.env'));
    }

    public function test_config_cache_round_trip(): void
    {
        $dir = sys_get_temp_dir() . '/exora-config-' . uniqid();
        mkdir($dir . '/config', 0775, true);
        file_put_contents($dir . '/config/app.php', "<?php return ['name' => 'Exora', 'debug' => false];");
        file_put_contents($dir . '/config/database.php', "<?php return ['default' => 'sqlite'];");

        $cache = new ConfigCache();
        $loaded = $cache->loadDirectory($dir . '/config');

        $this->assertSame(['app' => ['name' => 'Exora', 'debug' => false], 'database' => ['default' => 'sqlite']], $loaded);

        $cachePath = $dir . '/bootstrap/cache/config.php';
        $cache->write($cachePath, $loaded);

        $this->assertTrue($cache->exists($cachePath));
        $this->assertSame($loaded, $cache->read($cachePath));

        unlink($dir . '/config/app.php');
        unlink($dir . '/config/database.php');
        unlink($cachePath);
        rmdir($dir . '/config');
        rmdir($dir . '/bootstrap/cache');
        rmdir($dir . '/bootstrap');
        rmdir($dir);
    }

    public function test_dotenv_parses_quotes_comments_booleans_and_export(): void
    {
        $parsed = Dotenv::parse(<<<'ENV'
# comment
APP_NAME="Exora Framework"
APP_ENV=local
APP_DEBUG=true
APP_EMPTY=
QUOTED='single # not comment'
INLINE=value # trailing comment
export EXPORTED=yes
NULL_VALUE=null
ENV);

        $this->assertSame('Exora Framework', $parsed['APP_NAME']);
        $this->assertSame('local', $parsed['APP_ENV']);
        $this->assertTrue($parsed['APP_DEBUG']);
        $this->assertSame('', $parsed['APP_EMPTY']);
        $this->assertSame('single # not comment', $parsed['QUOTED']);
        $this->assertSame('value', $parsed['INLINE']);
        $this->assertSame('yes', $parsed['EXPORTED']);
        $this->assertNull($parsed['NULL_VALUE']);
    }

    public function test_dotenv_load_and_env_helper(): void
    {
        $file = sys_get_temp_dir() . '/exora-env-' . uniqid() . '.env';
        file_put_contents($file, "EXORA_TEST_KEY=hello\nEXORA_TEST_FLAG=false\n");

        $this->assertTrue(Dotenv::load($file));
        $this->assertSame('hello', env('EXORA_TEST_KEY'));
        $this->assertFalse(env('EXORA_TEST_FLAG'));
        $this->assertSame('default', env('EXORA_MISSING_KEY', 'default'));

        unlink($file);
    }

    public function test_events_dispatcher_calls_listeners_and_until(): void
    {
        $dispatcher = new Dispatcher();
        $calls = [];

        $dispatcher->listen(EventStub::class, function (EventStub $e) use (&$calls): void {
            $calls[] = 'first:' . $e->name;
        });
        $dispatcher->listen(EventStub::class, function (EventStub $e) use (&$calls): string {
            $calls[] = 'second';

            return 'stopped';
        });

        $dispatcher->dispatch(new EventStub('x'));
        $this->assertSame(['first:x', 'second'], $calls);

        $this->assertSame('stopped', $dispatcher->until(new EventStub('y')));
    }

    public function test_events_respect_stoppable_events(): void
    {
        $dispatcher = new Dispatcher();
        $count = 0;
        $dispatcher->listen(StoppableEventStub::class, function (StoppableEventStub $e) use (&$count): void {
            $count++;
            $e->stop();
        });
        $dispatcher->listen(StoppableEventStub::class, function () use (&$count): void {
            $count++;
        });

        $dispatcher->dispatch(new StoppableEventStub());
        $this->assertSame(1, $count);
    }

    public function test_str_and_arr_helpers(): void
    {
        $this->assertSame('UserProfile', Str::studly('user_profile'));
        $this->assertSame('userProfile', Str::camel('user_profile'));
        $this->assertSame('user_profile', Str::snake('UserProfile'));
        $this->assertSame('user-profile', Str::kebab('UserProfile'));
        $this->assertSame('users', Str::plural('user'));
        $this->assertSame('categories', Str::plural('category'));
        $this->assertSame('user', Str::singular('users'));

        $array = ['a' => ['b' => ['c' => 1]]];
        $this->assertSame(1, Arr::get($array, 'a.b.c'));
        $this->assertTrue(Arr::has($array, 'a.b.c'));
        $this->assertFalse(Arr::has($array, 'a.x'));
        Arr::set($array, 'a.b.d', 2);
        $this->assertSame(2, Arr::get($array, 'a.b.d'));
        Arr::forget($array, 'a.b.c');
        $this->assertFalse(Arr::has($array, 'a.b.c'));
        $this->assertSame(['x' => 1], Arr::only(['x' => 1, 'y' => 2], ['x']));
        $this->assertSame(['y' => 2], Arr::except(['x' => 1, 'y' => 2], ['x']));
    }

    public function test_collection_helpers(): void
    {
        $collection = collect([1, 2, 3, 4]);
        $mapped = $collection->filter(fn (int $v): bool => $v % 2 === 0)->map(fn (int $v): int => $v * 10);

        $this->assertSame([20, 40], $mapped->values());
        $this->assertSame(2, $mapped->count());
        $this->assertSame(20, $mapped->first());
        $this->assertTrue(collect()->isEmpty());
        $this->assertInstanceOf(Collection::class, $mapped);
    }
}

class EventStub
{
    public function __construct(public string $name)
    {
    }
}

class StoppableEventStub implements StoppableEventInterface
{
    private bool $stopped = false;

    public function stop(): void
    {
        $this->stopped = true;
    }

    public function isPropagationStopped(): bool
    {
        return $this->stopped;
    }
}
