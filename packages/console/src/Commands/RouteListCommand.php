<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;

class RouteListCommand extends Command
{
    protected string $name = 'route:list';

    protected string $description = 'List all registered routes';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $app = Application::getInstance();

        if ($app === null) {
            $output->error('Application has not been bootstrapped.');

            return 1;
        }

        $routerClass = \Exora\Http\Router\Router::class;

        if (!$app->has($routerClass)) {
            $output->error('Router is not available. Bind the Router instance in the container.');

            return 1;
        }

        $router = $app->make($routerClass);

        if (!$router instanceof \Exora\Http\Router\Router) {
            $output->error('Router is not available.');

            return 1;
        }

        $rows = [];

        foreach ($router->getRoutes()->toArray() as $route) {
            $rows[] = [
                $route['method'],
                $route['uri'],
                $route['name'] ?? '',
                $route['action'],
                implode(',', $route['middleware']),
            ];
        }

        if ($rows === []) {
            $output->info('No routes registered.');

            return 0;
        }

        $output->table(['Method', 'URI', 'Name', 'Action', 'Middleware'], $rows);

        return 0;
    }
}
