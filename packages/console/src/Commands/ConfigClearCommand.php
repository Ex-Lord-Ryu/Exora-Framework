<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;

class ConfigClearCommand extends Command
{
    protected string $name = 'config:clear';

    protected string $description = 'Remove the cached configuration file';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $app = Application::getInstance();

        if ($app === null) {
            $output->error('Application has not been bootstrapped.');

            return 1;
        }

        $path = $app->configCachePath();

        if (is_file($path) && !unlink($path)) {
            $output->error("Could not remove {$path}");

            return 1;
        }

        $output->success('Configuration cache cleared.');

        return 0;
    }
}
