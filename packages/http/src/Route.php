<?php

declare(strict_types=1);

namespace Exora\Http;

use Closure;
use Exora\Core\Application;
use Exora\Http\Router\Route as RegisteredRoute;
use Exora\Http\Router\Router;

/**
 * Static shortcut to the application's router, so route files can write
 * Route::get(...) as well as $router->get(...).
 */
final class Route
{
    /** @param Closure|array<int|string, mixed> $action */
    public static function get(string $uri, Closure|array $action): RegisteredRoute
    {
        return self::router()->get($uri, $action);
    }

    /** @param Closure|array<int|string, mixed> $action */
    public static function post(string $uri, Closure|array $action): RegisteredRoute
    {
        return self::router()->post($uri, $action);
    }

    /** @param Closure|array<int|string, mixed> $action */
    public static function put(string $uri, Closure|array $action): RegisteredRoute
    {
        return self::router()->put($uri, $action);
    }

    /** @param Closure|array<int|string, mixed> $action */
    public static function patch(string $uri, Closure|array $action): RegisteredRoute
    {
        return self::router()->patch($uri, $action);
    }

    /** @param Closure|array<int|string, mixed> $action */
    public static function delete(string $uri, Closure|array $action): RegisteredRoute
    {
        return self::router()->delete($uri, $action);
    }

    /** @param Closure|array<int|string, mixed> $action */
    public static function options(string $uri, Closure|array $action): RegisteredRoute
    {
        return self::router()->options($uri, $action);
    }

    /** @param Closure|array<int|string, mixed> $action */
    public static function any(string $uri, Closure|array $action): RegisteredRoute
    {
        return self::router()->any($uri, $action);
    }

    /**
     * @param list<string>|string $methods
     * @param Closure|array<int|string, mixed> $action
     */
    public static function match(array|string $methods, string $uri, Closure|array $action): RegisteredRoute
    {
        return self::router()->match($methods, $uri, $action);
    }

    /**
     * @param class-string $controller
     * @param array<string, mixed> $options only / except
     */
    public static function resource(string $uri, string $controller, array $options = []): void
    {
        self::router()->resource($uri, $controller, $options);
    }

    /**
     * @param class-string $controller
     * @param array{only?: list<string>, except?: list<string>} $options
     */
    public static function apiResource(string $uri, string $controller, array $options = []): void
    {
        self::router()->apiResource($uri, $controller, $options);
    }

    /** @param array{prefix?: string, name?: string, as?: string, middleware?: list<string>, where?: array<string, string>} $attributes */
    public static function group(array $attributes, callable $callback): void
    {
        self::router()->group($attributes, $callback);
    }

    /** @param array<string, mixed> $parameters */
    public static function url(string $name, array $parameters = []): string
    {
        return self::router()->url($name, $parameters);
    }

    private static function router(): Router
    {
        $app = Application::getInstance();
        $router = $app !== null && $app->has(Router::class) ? $app->make(Router::class) : null;

        if (!$router instanceof Router) {
            throw new \RuntimeException('Router is not bound. Register routes from public/index.php or the console kernel.');
        }

        return $router;
    }
}
