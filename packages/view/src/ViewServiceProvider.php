<?php

declare(strict_types=1);

namespace Exora\View;

use Exora\Core\Application;
use Exora\Core\ServiceProvider;

class ViewServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ViewFactory::class, function (Application $app): ViewFactory {
            $views = (string) $app->config('view.path', $app->basePath('resources' . DIRECTORY_SEPARATOR . 'views'));
            $cache = (string) $app->config('view.compiled', $app->basePath('storage' . DIRECTORY_SEPARATOR . 'framework' . DIRECTORY_SEPARATOR . 'views'));

            return new ViewFactory($views, $cache);
        });

        $this->app->alias(ViewFactory::class, 'view');
    }
}
