<?php

declare(strict_types=1);

namespace Exora\Core;

use Exora\Core\Container\Container;

abstract class ServiceProvider
{
    public function __construct(protected Container $app)
    {
    }

    /**
     * Register bindings in the container. Only bindings here.
     */
    abstract public function register(): void;

    /**
     * Perform actions after all providers have registered.
     */
    public function boot(): void
    {
    }
}
