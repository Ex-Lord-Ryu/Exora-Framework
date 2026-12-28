<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;
use Exora\Http\Router\RouteCache;
use Exora\Http\Router\Router;

class RouteCacheCommand extends Command
{
    protected string $name = 'route:cache';

    protected string $description = 'Cache the routes into one file (run again after changing them)';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $app = app();
        $bootstrap = $app->basePath('bootstrap' . DIRECTORY_SEPARATOR . 'http.php');

        // Without the call below the cache would be written and never read.
        if (!is_file($bootstrap) || !str_contains((string) file_get_contents($bootstrap), '->load(')) {
            $output->error(Locale::choose(
                'bootstrap/http.php belum membaca cache. Lihat "route:cache" di panduan routing.',
                'bootstrap/http.php does not read the cache yet. See "route:cache" in the routing guide.',
            ));

            return 1;
        }

        $router = $app->make(Router::class);

        if (!$router instanceof Router) {
            $output->error('The router is not available.');

            return 1;
        }

        $closures = RouteCache::uncacheable($router->getRoutes());

        if ($closures !== []) {
            $output->error(Locale::choose(
                'Route dengan closure tidak bisa di-cache. Pindahkan ke controller: ',
                'Closure routes cannot be cached. Move them to a controller: ',
            ) . implode(', ', $closures));

            return 1;
        }

        RouteCache::write(RouteCache::path($app->basePath()), $router->getRoutes());
        $output->success(Locale::choose(
            'Route di-cache. Jalankan lagi setiap route berubah.',
            'Routes cached. Run this again whenever a route changes.',
        ));

        return 0;
    }
}
