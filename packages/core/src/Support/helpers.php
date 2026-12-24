<?php

declare(strict_types=1);

use Exora\Core\Application;
use Exora\Core\Config\Repository as ConfigRepository;
use Exora\Core\Container\Container;
use Exora\Core\Env\Dotenv;
use Exora\Core\Events\Dispatcher;
use Exora\Core\Support\Collection;

if (!function_exists('app')) {
    /**
     * Resolve the application or a service from its container.
     *
     * @param array<string, mixed> $parameters
     */
    function app(?string $abstract = null, array $parameters = []): mixed
    {
        $app = Application::getInstance();

        if ($app === null) {
            throw new RuntimeException('Exora application has not been created yet.');
        }

        if ($abstract === null) {
            return $app;
        }

        return $app->make($abstract, $parameters);
    }
}

if (!function_exists('env')) {
    /**
     * Read an environment variable (use only inside config/ files).
     */
    function env(string $key, mixed $default = null): mixed
    {
        return Dotenv::get($key, $default);
    }
}

if (!function_exists('config')) {
    /**
     * Get or set a configuration value using dot notation.
     */
    function config(?string $key = null, mixed $default = null): mixed
    {
        $app = Application::getInstance();
        $config = $app?->make('config');

        if (!$config instanceof ConfigRepository) {
            return $default instanceof Closure ? $default() : $default;
        }

        if ($key === null) {
            return $config;
        }

        return $config->get($key, $default);
    }
}

if (!function_exists('value')) {
    /**
     * Return the value of a closure, or the value itself.
     */
    function value(mixed $value, mixed ...$args): mixed
    {
        return $value instanceof Closure ? $value(...$args) : $value;
    }
}

if (!function_exists('collect')) {
    /**
     * Wrap an array into a Collection.
     *
     * @param array<array-key, mixed> $items
     */
    function collect(array $items = []): Collection
    {
        return new Collection($items);
    }
}

if (!function_exists('event')) {
    /**
     * Dispatch an event.
     */
    function event(object $event): object
    {
        $app = Application::getInstance();

        if ($app === null) {
            return $event;
        }

        $dispatcher = $app->make('events');

        if ($dispatcher instanceof Dispatcher) {
            $dispatcher->dispatch($event);
        }

        return $event;
    }
}

if (!function_exists('logger')) {
    /**
     * Get a logger channel.
     */
    function logger(?string $channel = null): Psr\Log\LoggerInterface
    {
        $app = Application::getInstance();

        if ($app === null) {
            throw new RuntimeException('Exora application has not been created yet.');
        }

        $manager = $app->make('log');

        if ($manager instanceof Exora\Core\Log\LogManager) {
            return $manager->channel($channel);
        }

        return new Psr\Log\NullLogger();
    }
}

if (!function_exists('__')) {
    /**
     * Translate a line using lang/{app.locale}.php. A line without a
     * translation is returned as written, so the default language needs no file.
     *
     * @param array<string, string|int> $replace values for ":name" placeholders
     */
    function __(string $key, array $replace = []): string
    {
        static $files = [];

        $app = \Exora\Core\Application::getInstance();
        $line = $key;

        if ($app !== null) {
            $locale = (string) $app->config('app.locale', '');

            if (preg_match('/^[A-Za-z_-]+$/', $locale) === 1) {
                $path = $app->basePath('lang' . DIRECTORY_SEPARATOR . $locale . '.php');
                $files[$path] ??= is_file($path) ? (array) require $path : [];
                // An empty entry is one still waiting for its translation.
                $translated = (string) ($files[$path][$key] ?? '');
                $line = $translated !== '' ? $translated : $key;
            }
        }

        $pairs = [];

        foreach ($replace as $name => $value) {
            $pairs[':' . $name] = (string) $value;
        }

        return strtr($line, $pairs);
    }
}

if (!function_exists('now')) {
    function now(): \Exora\Core\Support\Date
    {
        return \Exora\Core\Support\Date::now();
    }
}

if (!function_exists('today')) {
    function today(): \Exora\Core\Support\Date
    {
        return \Exora\Core\Support\Date::today();
    }
}
