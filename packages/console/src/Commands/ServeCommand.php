<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;

class ServeCommand extends Command
{
    protected string $name = 'serve';

    protected string $description = 'Serve the application on the PHP development server';

    protected ?array $accepts = ['host', 'port'];

    public function handle(Input $input, Output $output): int
    {
        $host = $input->option('host', '127.0.0.1');
        $port = $input->option('port', '8000');

        $host = is_string($host) ? $host : '127.0.0.1';
        $port = is_string($port) ? $port : '8000';

        $app = \Exora\Core\Application::getInstance();

        if ($app === null) {
            $output->error('Application has not been bootstrapped.');

            return 1;
        }

        $public = $app->basePath('public');

        if (!is_dir($public)) {
            $output->error("Public directory not found: {$public}");

            return 1;
        }

        $output->info("Exora development server started at http://{$host}:{$port}");

        $command = sprintf(
            '%s -S %s -t %s',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($host . ':' . $port),
            escapeshellarg($public),
        );

        passthru($command, $exitCode);

        return (int) $exitCode;
    }
}
