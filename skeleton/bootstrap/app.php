<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Exora\Ai\AiServiceProvider;
use Exora\Auth\AuthServiceProvider;
use Exora\Cache\CacheServiceProvider;
use Exora\Console\Commands\ConfigCacheCommand;
use Exora\Console\Commands\DbTableCommand;
use Exora\Console\Commands\DocsCheckCommand;
use Exora\Console\Commands\KeyGenerateCommand;
use Exora\Console\Commands\MakeAgentCommand;
use Exora\Console\Commands\MakeControllerCommand;
use Exora\Console\Commands\MakeJobCommand;
use Exora\Console\Commands\MakeMiddlewareCommand;
use Exora\Console\Commands\MakeMigrationCommand;
use Exora\Console\Commands\MakeModelCommand;
use Exora\Console\Commands\MakeSeederCommand;
use Exora\Console\Commands\MakeToolCommand;
use Exora\Console\Commands\MigrateCommand;
use Exora\Console\Commands\MigrateRollbackCommand;
use Exora\Console\Commands\MigrateStatusCommand;
use Exora\Console\Commands\RouteListCommand;
use Exora\Console\Commands\ServeCommand;
use Exora\Console\Commands\ViewClearCommand;
use Exora\Core\Application;
use Exora\Database\DatabaseServiceProvider;
use Exora\Http\Router\Router;
use Exora\Queue\Commands\QueueFailedCommand;
use Exora\Queue\Commands\QueueFlushCommand;
use Exora\Queue\Commands\QueueRetryCommand;
use Exora\Queue\Commands\QueueWorkCommand;
use Exora\Queue\QueueServiceProvider;
use Exora\Scheduler\Commands\ScheduleListCommand;
use Exora\Scheduler\Commands\ScheduleRunCommand;
use Exora\Scheduler\SchedulerServiceProvider;
use Exora\Session\SessionServiceProvider;
use Exora\Validation\ValidationServiceProvider;
use Exora\View\ViewServiceProvider;

require __DIR__ . '/../vendor/autoload.php';

$app = new Application(dirname(__DIR__));
$app->registerProviders([
    DatabaseServiceProvider::class,
    SessionServiceProvider::class,
    ValidationServiceProvider::class,
    ViewServiceProvider::class,
    AuthServiceProvider::class,
    CacheServiceProvider::class,
    QueueServiceProvider::class,
    SchedulerServiceProvider::class,
    AiServiceProvider::class,
    AppServiceProvider::class,
]);
$app->bootstrap();

// Console commands.
if ($app->runningInConsole() && PHP_SAPI === 'cli' && isset($_SERVER['argv'][0]) && str_contains((string) $_SERVER['argv'][0], 'exora')) {
    $router = new Router();
    $app->instance(Router::class, $router);

    if (is_file(dirname(__DIR__) . '/routes/web.php')) {
        require dirname(__DIR__) . '/routes/web.php';
    }

    if (is_file(dirname(__DIR__) . '/routes/api.php')) {
        require dirname(__DIR__) . '/routes/api.php';
    }

    $console = new \Exora\Console\Application('Exora', Application::VERSION);

    foreach ([
        new ServeCommand(),
        new MakeModelCommand(),
        new MakeControllerCommand(),
        new MakeMiddlewareCommand(),
        new MakeMigrationCommand(),
        new MakeSeederCommand(),
        new MakeJobCommand(),
        new MakeAgentCommand(),
        new MakeToolCommand(),
        new MigrateCommand(),
        new MigrateRollbackCommand(),
        new MigrateStatusCommand(),
        new DbTableCommand(),
        new RouteListCommand(),
        new ConfigCacheCommand(),
        new ViewClearCommand(),
        new KeyGenerateCommand(),
        new DocsCheckCommand(),
        new QueueWorkCommand(),
        new QueueFailedCommand(),
        new QueueRetryCommand(),
        new QueueFlushCommand(),
        new ScheduleRunCommand(),
        new ScheduleListCommand(),
    ] as $command) {
        $console->add($command);
    }

    exit($console->run());
}

return $app;
