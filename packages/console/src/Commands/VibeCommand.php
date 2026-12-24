<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Kernel;
use Exora\Console\Support\Vibe;
use Exora\Core\Application;
use Exora\Core\Config\Repository;
use Exora\Core\Env\Dotenv;
use Exora\Core\Support\Locale;

/**
 * Shared by the vibe:* commands.
 */
abstract class VibeCommand extends Command
{
    protected function app(): Application
    {
        return Application::getInstance() ?? throw new \RuntimeException('Application has not been bootstrapped.');
    }

    protected function local(): bool
    {
        return $this->app()->config('app.env') === 'local';
    }

    /**
     * The same question for commands that run without starting the
     * application: the environment, then .env. Also sets the time zone.
     */
    protected function localFromEnv(): bool
    {
        $file = $this->app()->environmentPath();
        $env = is_file($file) ? Dotenv::parse((string) file_get_contents($file)) : [];
        $zone = $env['APP_TIMEZONE'] ?? null;

        if (is_string($zone) && $zone !== '') {
            @date_default_timezone_set($zone);
        }

        // Messages follow the project's language without its configuration.
        $config = $this->app()->make('config');

        if ($config instanceof Repository && $config->get('app.locale') === null) {
            $config->set('app.locale', $env['APP_LOCALE'] ?? 'id');
        }

        return (getenv('APP_ENV') ?: ($env['APP_ENV'] ?? 'production')) === 'local';
    }

    protected function vibe(): Vibe
    {
        $app = $this->app();
        $lines = [];

        foreach ((new Kernel($app))->all() as $command) {
            $lines[$command->name()] = "`{$command->name()}` — {$command->description()}";
        }

        ksort($lines);

        return new Vibe(
            $app->basePath(),
            array_values($lines),
            Locale::choose('Indonesian', 'English'),
            (bool) $app->config('app.strict', false),
        );
    }
}
