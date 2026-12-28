<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;
use Exora\Http\Router\RouteCache;

class RouteClearCommand extends Command
{
    protected string $name = 'route:clear';

    protected string $description = 'Remove the route cache';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $path = RouteCache::path(app()->basePath());

        if (is_file($path)) {
            unlink($path);
        }

        $output->success(Locale::choose('Cache route dihapus.', 'Route cache removed.'));

        return 0;
    }
}
