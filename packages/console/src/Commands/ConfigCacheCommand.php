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

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $app = Application::getInstance();

        if ($app === null) {
            $output->error('Application has not been bootstrapped.');

            return 1;
        }

        // Read from the files alone: what was loaded at boot may be the old cache.
        $cache = new \Exora\Core\Config\ConfigCache();
        $config = $cache->loadDirectory($app->configPath());

        $path = $app->configCachePath();
        $cache->write($path, $config);
        $output->success("Configuration cached successfully: {$path}");

        return 0;
    }
}
