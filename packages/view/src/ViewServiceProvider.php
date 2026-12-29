<?php

declare(strict_types=1);

namespace Exora\View;

use Exora\Core\Application;
use Exora\Core\ServiceProvider;
use Exora\Session\Session;
use Exora\Validation\MessageBag;
use Psr\Log\LoggerInterface;

class ViewServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ViewFactory::class, function (Application $app): ViewFactory {
            $views = (string) $app->config('view.path', $app->basePath('resources' . DIRECTORY_SEPARATOR . 'views'));
            $cache = (string) $app->config('view.compiled', $app->basePath('storage' . DIRECTORY_SEPARATOR . 'framework' . DIRECTORY_SEPARATOR . 'views'));

            $factory = new ViewFactory($views, $cache);

            if (filter_var($app->config('app.debug', false), FILTER_VALIDATE_BOOLEAN)) {
                $factory->compiler()->onUnknownDirective(static function (string $name, ?string $path) use ($app): void {
                    $message = "Unknown directive @{$name} in " . ($path ?? 'a view') . ': it is printed as written. Write @@' . $name . ' if that is meant.';

                    if ($app->has(LoggerInterface::class)) {
                        $logger = $app->make(LoggerInterface::class);

                        if ($logger instanceof LoggerInterface) {
                            $logger->warning($message);

                            return;
                        }
                    }

                    error_log($message);
                });
            }
            $factory->share('errors', static fn (): MessageBag => new MessageBag(self::flashedErrors($app)));

            return $factory;
        });

        $this->app->alias(ViewFactory::class, 'view');
    }

    /**
     * Validation errors from the previous request. Never starts a session.
     *
     * @return array<string, list<string>>
     */
    protected static function flashedErrors(Application $app): array
    {
        $session = $app->has(Session::class) ? $app->make(Session::class) : null;

        return $session instanceof Session && $session->isStarted() ? $session->getErrors() : [];
    }
}
