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

if (!function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        $app = Application::getInstance() ?? throw new RuntimeException('Exora application has not been created yet.');

        return $app->basePath($path);
    }
}

if (!function_exists('storage_path')) {
    function storage_path(string $path = ''): string
    {
        return base_path('storage' . ($path === '' ? '' : DIRECTORY_SEPARATOR . ltrim($path, '/\\')));
    }
}

if (!function_exists('public_path')) {
    function public_path(string $path = ''): string
    {
        return base_path('public' . ($path === '' ? '' : DIRECTORY_SEPARATOR . ltrim($path, '/\\')));
    }
}

if (!function_exists('dump')) {
    /**
     * Show values while developing.
     */
    function dump(mixed ...$values): void
    {
        foreach ($values as $value) {
            ob_start();
            var_dump($value);
            $text = (string) ob_get_clean();

            echo PHP_SAPI === 'cli' ? $text : '<pre>' . htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE) . '</pre>';
        }
    }
}

if (!function_exists('dd')) {
    /**
     * dump() and stop.
     */
    function dd(mixed ...$values): never
    {
        dump(...$values);

        exit(1);
    }
}

if (!function_exists('data_get')) {
    /**
     * Read "a.b.0.c" from arrays and objects; "*" reads every item.
     */
    function data_get(mixed $target, string|int|null $key, mixed $default = null): mixed
    {
        if ($key === null) {
            return $target;
        }

        $segments = explode('.', (string) $key);

        while ($segments !== []) {
            $segment = array_shift($segments);

            if ($segment === '*') {
                if (!is_iterable($target)) {
                    return value($default);
                }

                $rest = $segments === [] ? null : implode('.', $segments);
                $result = [];

                foreach ($target as $item) {
                    $result[] = data_get($item, $rest, $default);
                }

                return $result;
            }

            if (is_array($target) && array_key_exists($segment, $target)) {
                $target = $target[$segment];
            } elseif ($target instanceof ArrayAccess && $target->offsetExists($segment)) {
                $target = $target[$segment];
            } elseif (is_object($target) && isset($target->{$segment})) {
                $target = $target->{$segment};
            } else {
                return value($default);
            }
        }

        return $target;
    }
}

if (!function_exists('optional')) {
    function optional(mixed $value, ?callable $callback = null): mixed
    {
        if ($callback !== null) {
            return $value === null ? null : $callback($value);
        }

        return $value ?? new Exora\Core\Support\Optional();
    }
}

if (!function_exists('tap')) {
    /**
     * Do something with a value and give the value back.
     *
     * @template T
     * @param T $value
     * @param callable(T): mixed $callback
     * @return T
     */
    function tap(mixed $value, callable $callback): mixed
    {
        $callback($value);

        return $value;
    }
}

if (!function_exists('retry')) {
    /**
     * Run $callback until it stops throwing, at most $times times.
     */
    function retry(int $times, callable $callback, int $sleepMilliseconds = 0): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $callback($attempt);
            } catch (Throwable $e) {
                if ($attempt >= $times) {
                    throw $e;
                }

                usleep($sleepMilliseconds * 1000);
            }
        }
    }
}

if (!function_exists('report')) {
    /**
     * Log an exception that was caught and handled.
     */
    function report(Throwable $exception): void
    {
        logger()->error($exception->getMessage(), ['exception' => $exception]);
    }
}

if (!function_exists('encrypt')) {
    function encrypt(mixed $value): string
    {
        $key = (string) config('app.key', '');

        return (new Exora\Core\Crypto\Encrypter(str_starts_with($key, 'base64:') ? substr($key, 7) : $key))->encrypt($value);
    }
}

if (!function_exists('decrypt')) {
    function decrypt(string $payload): mixed
    {
        $key = (string) config('app.key', '');

        return (new Exora\Core\Crypto\Encrypter(str_starts_with($key, 'base64:') ? substr($key, 7) : $key))->decryptOrFail($payload);
    }
}

if (!function_exists('trans_choice')) {
    /**
     * __() with a form for each number: "one car|:count cars", or
     * "{0} no cars|{1} one car|[2,*] :count cars".
     *
     * @param array<string, string|int> $replace
     */
    function trans_choice(string $key, int|float $number, array $replace = []): string
    {
        $forms = explode('|', __($key));
        $chosen = null;

        foreach ($forms as $i => $form) {
            if (preg_match('/^\s*(?:\{(-?\d+)\}|\[(-?\d+|\*)\s*,\s*(-?\d+|\*)\])\s*(.*)$/s', $form, $match) !== 1) {
                continue;
            }

            $matches = $match[1] !== ''
                ? $number == (int) $match[1]
                : ($match[2] === '*' || $number >= (int) $match[2]) && ($match[3] === '*' || $number <= (int) $match[3]);
            $forms[$i] = $match[4];

            if ($matches) {
                $chosen ??= $match[4];
            }
        }

        $chosen ??= $number == 1 ? $forms[0] : ($forms[1] ?? $forms[0]);
        $pairs = [':count' => (string) $number];

        foreach ($replace as $name => $value) {
            $pairs[':' . $name] = (string) $value;
        }

        return strtr($chosen, $pairs);
    }
}
