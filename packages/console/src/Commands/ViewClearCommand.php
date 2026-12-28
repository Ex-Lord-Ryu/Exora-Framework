<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;

class ViewClearCommand extends Command
{
    protected string $name = 'view:clear';

    protected string $description = 'Clear all compiled view files';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $app = Application::getInstance();

        if ($app === null) {
            $output->error('Application has not been bootstrapped.');

            return 1;
        }

        $cache = (string) $app->config('view.compiled', $app->basePath('storage/framework/views'));
        $count = 0;

        foreach (glob(rtrim($cache, '/\\') . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
            if (@unlink($file)) {
                $count++;
            }
        }

        $output->success("Compiled views cleared ({$count} files).");

        return 0;
    }
}
