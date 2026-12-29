<?php

declare(strict_types=1);

namespace Exora\Core;

use Exora\Core\Config\ConfigCache;
use Exora\Core\Config\Repository as ConfigRepository;
use Exora\Core\Container\Container;
use Exora\Core\Env\Dotenv;
use Exora\Core\Events\Dispatcher;
use Exora\Core\Log\LogManager;

class Application extends Container
{
    public const VERSION = '1.10.0';

    public const ENV_LOCAL = 'local';
    public const ENV_PRODUCTION = 'production';
    public const ENV_TESTING = 'testing';

    protected static ?self $instance = null;

    protected ProviderRepository $providerRepository;

    protected bool $booted = false;

    protected bool $bootstrapped = false;

    protected string $basePath;

    /**
     * @param list<class-string<ServiceProvider>> $providers
     */
    public function __construct(string $basePath, protected array $providers = [])
    {
        $this->basePath = rtrim($basePath, '/\\');
        static::$instance = $this;

        $this->instance(self::class, $this);
        $this->instance(Container::class, $this);
        $this->instance(\Psr\Container\ContainerInterface::class, $this);

        $this->providerRepository = new ProviderRepository($this);
        $this->instance(ProviderRepository::class, $this->providerRepository);

        $this->singleton('config', fn (): ConfigRepository => new ConfigRepository());
        $this->singleton('events', fn (): Dispatcher => new Dispatcher());
        $this->singleton('log', fn (self $app): LogManager => new LogManager($app));
    }

    public static function getInstance(): ?self
    {
        return static::$instance;
    }

    public static function setInstance(?self $app): void
    {
        static::$instance = $app;
    }

    /**
     * Load environment, configuration, register and boot service providers.
     */
    public function bootstrap(): void
    {
        if ($this->bootstrapped) {
            return;
        }

        $this->loadEnvironment();
        $this->loadConfiguration();
        $this->applyTimezone();
        $this->registerConfiguredProviders();
        $this->providerRepository->boot();
        $this->bootstrapped = true;
        $this->booted = true;
    }

    /**
     * config "app.timezone"; without it PHP's own setting stays.
     */
    protected function applyTimezone(): void
    {
        $timezone = (string) $this->config('app.timezone', '');

        if ($timezone !== '' && !@date_default_timezone_set($timezone)) {
            throw new \RuntimeException("Unknown timezone [{$timezone}] in app.timezone.");
        }
    }

    public function isBootstrapped(): bool
    {
        return $this->bootstrapped;
    }

    public function isBooted(): bool
    {
        return $this->booted;
    }

    public function basePath(string $path = ''): string
    {
        return $path === '' ? $this->basePath : $this->basePath . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
    }

    public function configPath(string $path = ''): string
    {
        return $this->basePath('config' . ($path === '' ? '' : DIRECTORY_SEPARATOR . ltrim($path, '/\\')));
    }

    public function configCachePath(): string
    {
        return $this->basePath('bootstrap' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'config.php');
    }

    public function environmentPath(): string
    {
        return $this->basePath('.env');
    }

    public function config(?string $key = null, mixed $default = null): mixed
    {
        /** @var ConfigRepository $config */
        $config = $this->make('config');

        return $config->get($key, $default);
    }

    public function environment(): string
    {
        return (string) $this->config('app.env', self::ENV_PRODUCTION);
    }

    public function isLocal(): bool
    {
        return $this->environment() === self::ENV_LOCAL;
    }

    public function isProduction(): bool
    {
        return $this->environment() === self::ENV_PRODUCTION;
    }

    public function isDebug(): bool
    {
        return (bool) $this->config('app.debug', false);
    }

    public function runningInConsole(): bool
    {
        return PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';
    }

    /**
     * Register additional service providers at runtime.
     *
     * @param class-string<ServiceProvider>|list<class-string<ServiceProvider>> ...$providers
     */
    public function registerProviders(string|array ...$providers): void
    {
        $flattened = [];

        foreach ($providers as $provider) {
            foreach (is_array($provider) ? $provider : [$provider] as $item) {
                $flattened[] = $item;
            }
        }

        $this->providerRepository->register($flattened);
    }

    /**
     * @return list<class-string<ServiceProvider>>
     */
    public function getRegisteredProviders(): array
    {
        return $this->providerRepository->registered();
    }

    protected function loadEnvironment(): void
    {
        Dotenv::load($this->environmentPath());
    }

    protected function loadConfiguration(): void
    {
        /** @var ConfigRepository $config */
        $config = $this->make('config');

        if (is_file($this->configCachePath())) {
            $config->merge((new ConfigCache())->read($this->configCachePath()));
        } elseif (is_dir($this->configPath())) {
            $config->merge((new ConfigCache())->loadDirectory($this->configPath()));
        }

        // Environment fallbacks when config/app.php does not define them.
        if (!$config->has('app.env')) {
            $config->set('app.env', Dotenv::get('APP_ENV', self::ENV_PRODUCTION));
        }

        if (!$config->has('app.debug')) {
            $config->set('app.debug', (bool) Dotenv::get('APP_DEBUG', false));
        }
    }

    protected function registerConfiguredProviders(): void
    {
        if ($this->providers === []) {
            return;
        }

        $this->providerRepository->register($this->providers);
    }
}
