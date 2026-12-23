<?php

declare(strict_types=1);

namespace Exora\Tests\Queue;

use Exora\Core\Application;
use Exora\Database\DatabaseServiceProvider;
use Exora\Queue\QueueServiceProvider;
use PHPUnit\Framework\TestCase;

class QueueBootTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::setInstance(null);
    }

    public function test_boot_does_not_need_a_reachable_database(): void
    {
        $app = new Application(sys_get_temp_dir());
        $app->instance('config', new \Exora\Core\Config\Repository([
            'database' => ['default' => 'broken', 'connections' => ['broken' => [
                'driver' => 'sqlite',
                'database' => sys_get_temp_dir() . '/exora-missing-' . uniqid() . '/db.sqlite',
            ]]],
            'queue' => ['default' => 'database', 'connections' => ['database' => ['driver' => 'database']]],
        ]));
        $app->registerProviders(DatabaseServiceProvider::class, QueueServiceProvider::class);
        $app->bootstrap();

        $this->assertTrue($app->isBooted());
    }
}
