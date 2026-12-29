<?php

declare(strict_types=1);

namespace Exora\Queue\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;

/**
 * Workers hold the code they started with. Run this after a deploy.
 */
class QueueRestartCommand extends Command
{
    public const FILE = 'storage/queue-restart';

    protected string $name = 'queue:restart';

    protected string $description = 'Stop workers after their current job';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $app = Application::getInstance();

        if ($app === null || file_put_contents($app->basePath(self::FILE), bin2hex(random_bytes(8))) === false) {
            $output->error('Could not write ' . self::FILE . '.');

            return 1;
        }

        $output->success('Workers will stop after their current job. Their supervisor starts new ones.');

        return 0;
    }
}
