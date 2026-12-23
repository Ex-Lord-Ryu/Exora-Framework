<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;

class ConfigCacheCommand extends Command
{
    protected string $name = 'config:cache';

    protected string $description = 'Combine all configuration files into a single cached file';

    public function handle(Input $input, Output $output): int
    {
        $app = Application::getInstance();

        if ($app === null) {
            $output->error('Application has not been bootstrapped.');

            return 1;
        }

        $cache = new \Exora\Core\Config\ConfigCache();
        $config = $cache->loadDirectory($app->configPath());

        // Merge with the already-loaded runtime config so env-based values are resolved.
        $repository = $app->make('config');

        if ($repository instanceof \Exora\Core\Config\Repository) {
            $config = array_replace_recursive($config, $repository->all());
        }

        $path = $app->configCachePath();
        $cache->write($path, $config);
        $output->success("Configuration cached successfully: {$path}");

        return 0;
    }
}
