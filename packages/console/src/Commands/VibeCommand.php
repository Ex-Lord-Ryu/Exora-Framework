<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Kernel;
use Exora\Console\Support\Vibe;
use Exora\Core\Application;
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
