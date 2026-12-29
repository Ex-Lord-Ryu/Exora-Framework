<?php

declare(strict_types=1);

namespace Exora\Console;

use Exora\Console\Commands\AdminCommand;
use Exora\Console\Commands\AiTableCommand;
use Exora\Console\Commands\ConfigCacheCommand;
use Exora\Console\Commands\ConfigClearCommand;
use Exora\Console\Commands\DbBackupCommand;
use Exora\Console\Commands\DbTableCommand;
use Exora\Console\Commands\DbWipeCommand;
use Exora\Console\Commands\DocsCheckCommand;
use Exora\Console\Commands\DoctorCommand;
use Exora\Console\Commands\DownCommand;
use Exora\Console\Commands\InstallCommand;
use Exora\Console\Commands\KeyGenerateCommand;
use Exora\Console\Commands\LangAddCommand;
use Exora\Console\Commands\LangCheckCommand;
use Exora\Console\Commands\LangTranslateCommand;
use Exora\Console\Commands\MakeAgentCommand;
use Exora\Console\Commands\MakeCommandCommand;
use Exora\Console\Commands\MakeControllerCommand;
use Exora\Console\Commands\MakeCrudCommand;
use Exora\Console\Commands\MakeFactoryCommand;
use Exora\Console\Commands\MakeJobCommand;
use Exora\Console\Commands\MakeMiddlewareCommand;
use Exora\Console\Commands\MakeMigrationCommand;
use Exora\Console\Commands\MakeModelCommand;
use Exora\Console\Commands\MakeNotificationCommand;
use Exora\Console\Commands\MakePdfCommand;
use Exora\Console\Commands\MakePolicyCommand;
use Exora\Console\Commands\MakeRequestCommand;
use Exora\Console\Commands\MakeSeederCommand;
use Exora\Console\Commands\MakeTestCommand;
use Exora\Console\Commands\MakeToolCommand;
use Exora\Console\Commands\MigrateCommand;
use Exora\Console\Commands\MigrateFreshCommand;
use Exora\Console\Commands\MigrateRefreshCommand;
use Exora\Console\Commands\MigrateResetCommand;
use Exora\Console\Commands\MigrateRollbackCommand;
use Exora\Console\Commands\MigrateStatusCommand;
use Exora\Console\Commands\NotificationTableCommand;
use Exora\Console\Commands\RoleCommand;
use Exora\Console\Commands\RouteCacheCommand;
use Exora\Console\Commands\RouteClearCommand;
use Exora\Console\Commands\RouteListCommand;
use Exora\Console\Commands\SeedCommand;
use Exora\Console\Commands\ServeCommand;
use Exora\Console\Commands\StorageLinkCommand;
use Exora\Console\Commands\TinkerCommand;
use Exora\Console\Commands\TokenCommand;
use Exora\Console\Commands\TwoFactorDisableCommand;
use Exora\Console\Commands\UpCommand;
use Exora\Console\Commands\UserCreateCommand;
use Exora\Console\Commands\VibeCheckpointCommand;
use Exora\Console\Commands\VibeCheckpointsCommand;
use Exora\Console\Commands\VibeDisableCommand;
use Exora\Console\Commands\VibeEnableCommand;
use Exora\Console\Commands\VibeMcpCommand;
use Exora\Console\Commands\VibeRunCommand;
use Exora\Console\Commands\VibeStatusCommand;
use Exora\Console\Commands\VibeUndoCommand;
use Exora\Console\Commands\ViewClearCommand;
use Exora\Core\Application as Container;
use Exora\Http\Router\Router;
use Exora\Queue\Commands\QueueFailedCommand;
use Exora\Queue\Commands\QueueFlushCommand;
use Exora\Queue\Commands\QueueRestartCommand;
use Exora\Queue\Commands\QueueRetryCommand;
use Exora\Queue\Commands\QueueRunJobCommand;
use Exora\Queue\Commands\QueueWorkCommand;
use Exora\Scheduler\Commands\ScheduleListCommand;
use Exora\Scheduler\Commands\ScheduleRunCommand;

/**
 * Builds the "php exora" console for a project: the framework's commands, plus
 * the project's routes so commands such as route:list can see them.
 */
class Kernel
{
    public function __construct(protected Container $app)
    {
    }

    /**
     * @param list<Command> $commands the project's own commands
     */
    public function console(array $commands = []): Application
    {
        $argv = (array) ($_SERVER['argv'] ?? []);
        $rescue = $this->rescue((string) ($argv[1] ?? ''), $argv);

        // These must work while a file of the project is broken: the
        // application is neither started nor its routes read.
        if ($rescue !== null) {
            $console = new Application('Exora', Container::VERSION);
            $console->add($rescue);

            return $console;
        }

        $this->app->bootstrap();
        $this->loadRoutes();

        $console = new Application('Exora', Container::VERSION);

        foreach ([...$this->commands(), ...$this->projectCommands(), ...$commands] as $command) {
            $console->add($command);
        }

        return $console;
    }

    /**
     * @param array<mixed> $argv
     */
    private function rescue(string $name, array $argv): ?Command
    {
        return match (true) {
            $name === 'vibe:undo' => new VibeUndoCommand(),
            $name === 'vibe:checkpoint' => new VibeCheckpointCommand(),
            $name === 'vibe:checkpoints' => new VibeCheckpointsCommand(),
            // The server only relays; each tool call starts the application.
            $name === 'vibe:mcp' && preg_grep('/^--tool=/', $argv) === [] => new VibeMcpCommand(),
            default => null,
        };
    }

    /**
     * Every command, the framework's and the project's, without loading routes.
     *
     * @return list<Command>
     */
    public function all(): array
    {
        return [...$this->commands(), ...$this->projectCommands()];
    }

    /**
     * @return list<Command>
     */
    protected function commands(): array
    {
        return [
            new InstallCommand(),
            new DoctorCommand(),
            new ServeCommand(),
            new DownCommand(),
            new UpCommand(),
            new StorageLinkCommand(),
            new SeedCommand(),
            new LangAddCommand(),
            new LangCheckCommand(),
            new LangTranslateCommand(),
            new MakeModelCommand(),
            new MakeControllerCommand(),
            new MakeMiddlewareCommand(),
            new MakeMigrationCommand(),
            new MakeSeederCommand(),
            new MakeJobCommand(),
            new MakeAgentCommand(),
            new MakeToolCommand(),
            new MakePdfCommand(),
            new MakeNotificationCommand(),
            new NotificationTableCommand(),
            new MakeCrudCommand(),
            new MakeCrudCommand(admin: true),
            new MakeRequestCommand(),
            new MakePolicyCommand(),
            new MakeFactoryCommand(),
            new MakeTestCommand(),
            new MakeCommandCommand(),
            new MigrateCommand(),
            new MigrateRollbackCommand(),
            new MigrateStatusCommand(),
            new MigrateResetCommand(),
            new MigrateRefreshCommand(),
            new MigrateFreshCommand(),
            new DbWipeCommand(),
            new AiTableCommand(),
            new DbTableCommand(),
            new DbBackupCommand(),
            new RouteCacheCommand(),
            new RouteClearCommand(),
            new TwoFactorDisableCommand(),
            new AdminCommand(),
            new AdminCommand(grant: false),
            new RoleCommand('grant'),
            new RoleCommand('revoke'),
            new RoleCommand('list'),
            new RoleCommand('assign'),
            new UserCreateCommand(),
            new TokenCommand('create'),
            new TokenCommand('list'),
            new TokenCommand('revoke'),
            new TinkerCommand(),
            new VibeEnableCommand(),
            new VibeDisableCommand(),
            new VibeStatusCommand(),
            new VibeMcpCommand(),
            new VibeRunCommand(),
            new VibeCheckpointCommand(),
            new VibeCheckpointsCommand(),
            new VibeUndoCommand(),
            new RouteListCommand(),
            new ConfigCacheCommand(),
            new ConfigClearCommand(),
            new ViewClearCommand(),
            new KeyGenerateCommand(),
            new DocsCheckCommand(),
            new QueueWorkCommand(),
            new QueueRestartCommand(),
            new QueueRunJobCommand(),
            new QueueFailedCommand(),
            new QueueRetryCommand(),
            new QueueFlushCommand(),
            new ScheduleRunCommand(),
            new ScheduleListCommand(),
        ];
    }

    /**
     * The classes in app/Console/Commands, built by the container.
     *
     * @return list<Command>
     */
    protected function projectCommands(): array
    {
        $directory = $this->app->basePath('app' . DIRECTORY_SEPARATOR . 'Console' . DIRECTORY_SEPARATOR . 'Commands');

        if (!is_dir($directory)) {
            return [];
        }

        $commands = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $path = (string) $file;

            if (!str_ends_with($path, '.php')) {
                continue;
            }

            $class = 'App\\Console\\Commands\\' . str_replace(['/', '\\'], '\\', substr($path, strlen($directory) + 1, -4));

            if (class_exists($class) && is_subclass_of($class, Command::class) && !(new \ReflectionClass($class))->isAbstract()) {
                $command = $this->app->make($class);

                if ($command instanceof Command) {
                    $commands[] = $command;
                }
            }
        }

        usort($commands, static fn (Command $a, Command $b): int => $a->name() <=> $b->name());

        return $commands;
    }

    protected function loadRoutes(): void
    {
        $router = new Router();
        $this->app->instance(Router::class, $router);

        $web = $this->app->basePath('routes' . DIRECTORY_SEPARATOR . 'web.php');
        $api = $this->app->basePath('routes' . DIRECTORY_SEPARATOR . 'api.php');

        // Same grouping as public/index.php, so route:list shows the real middleware.
        if (is_file($web)) {
            $router->group(['middleware' => ['web']], function () use ($router, $web): void {
                require $web;
            });
        }

        if (is_file($api)) {
            require $api;
        }
    }
}
