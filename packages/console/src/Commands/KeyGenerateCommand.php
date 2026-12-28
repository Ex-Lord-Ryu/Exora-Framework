<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Core\Crypto\Encrypter;

class KeyGenerateCommand extends Command
{
    protected string $name = 'key:generate';

    protected string $description = 'Generate an application encryption key';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $app = Application::getInstance();

        if ($app === null) {
            $output->error('Application has not been bootstrapped.');

            return 1;
        }

        $key = Encrypter::generateKey();
        $envFile = $app->environmentPath();

        if (!is_file($envFile)) {
            file_put_contents($envFile, "APP_KEY=base64:{$key}\n");
            $output->success("Application key set successfully in {$envFile}");

            return 0;
        }

        $content = (string) file_get_contents($envFile);

        if (preg_match('/^APP_KEY=.*$/m', $content) === 1) {
            $content = (string) preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=base64:' . $key, $content);
        } else {
            $content = rtrim($content, "\n") . "\nAPP_KEY=base64:" . $key . "\n";
        }

        file_put_contents($envFile, $content);
        $output->success('Application key set successfully.');

        return 0;
    }
}
