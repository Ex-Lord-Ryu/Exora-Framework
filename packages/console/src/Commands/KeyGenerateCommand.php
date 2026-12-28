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

    protected ?array $accepts = ['force'];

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

        // What was encrypted with the old key cannot be read with a new one.
        if (preg_match('/^APP_KEY=[ \t]*["\']?[^\s"\'#]/m', $content) === 1 && !$input->hasOption('force')) {
            $output->error('APP_KEY is already set. Sessions and two-factor secrets depend on it; add --force to replace it.');

            return 1;
        }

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
