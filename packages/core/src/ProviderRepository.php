<?php

declare(strict_types=1);

namespace Exora\Core;

use Exora\Core\Container\BindingResolutionException;
use Exora\Core\Container\Container;

class ProviderRepository
{
    /** @var list<class-string<ServiceProvider>> */
    protected array $providers = [];

    /** @var list<ServiceProvider> */
    protected array $booted = [];

    public function __construct(protected Container $app)
    {
    }

    /**
     * @param list<class-string<ServiceProvider>> $providers
     */
    public function register(array $providers): void
    {
        foreach ($providers as $providerClass) {
            if (in_array($providerClass, $this->providers, true)) {
                continue;
            }

            if (!class_exists($providerClass)) {
                throw new BindingResolutionException("Service provider [{$providerClass}] does not exist.");
            }

            $provider = new $providerClass($this->app);
            $provider->register();

            $this->providers[] = $providerClass;
            $this->booted[] = $provider;
        }
    }

    public function boot(): void
    {
        foreach ($this->booted as $provider) {
            $provider->boot();
        }
    }

    /**
     * @return list<class-string<ServiceProvider>>
     */
    public function registered(): array
    {
        return $this->providers;
    }
}
