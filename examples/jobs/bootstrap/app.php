<?php

declare(strict_types=1);

use Exora\Cache\CacheServiceProvider;
use Exora\Core\Application;
use Exora\Database\DatabaseServiceProvider;
use Exora\Queue\QueueServiceProvider;
use Exora\Scheduler\SchedulerServiceProvider;

require __DIR__ . '/../../../vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $file = __DIR__ . '/../app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

$app = new Application(dirname(__DIR__));
$app->registerProviders([
    DatabaseServiceProvider::class,
    CacheServiceProvider::class,
    QueueServiceProvider::class,
    SchedulerServiceProvider::class,
]);
$app->bootstrap();

return $app;
