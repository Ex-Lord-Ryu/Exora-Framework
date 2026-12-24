<?php

declare(strict_types=1);

namespace Exora\Http\Router;

/**
 * The routes as one plain PHP array, written by "php exora route:cache".
 * A closure cannot be written down, so only [Controller::class, 'method']
 * routes can be cached.
 */
class RouteCache
{
    public static function path(string $basePath): string
    {
        return $basePath . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'routes.php';
    }

    /**
     * Routes that keep the collection from being cached.
     *
     * @return list<string>
     */
    public static function uncacheable(RouteCollection $routes): array
    {
        $found = [];

        foreach ($routes->all() as $route) {
            $action = $route->action();

            if (!is_array($action) || !is_string($action[0] ?? null) || !is_string($action[1] ?? null)) {
                $found[] = implode('|', $route->methods()) . ' ' . $route->uri();
            }
        }

        return $found;
    }

    public static function write(string $path, RouteCollection $routes): void
    {
        $data = [];

        foreach ($routes->all() as $route) {
            $data[] = [
                'methods' => $route->methods(),
                'uri' => $route->uri(),
                'action' => $route->action(),
                'name' => $route->getName(),
                'middleware' => $route->getMiddleware(),
                'where' => $route->getWheres(),
                'defaults' => $route->getDefaults(),
            ];
        }

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }

        // Written aside and moved, so a request never reads half a file.
        $temporary = $path . '.' . bin2hex(random_bytes(4));
        file_put_contents($temporary, "<?php\n\nreturn " . var_export($data, true) . ";\n");
        rename($temporary, $path);

        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }
    }

    public static function load(string $path, RouteCollection $routes): void
    {
        /** @var list<array{methods: list<string>, uri: string, action: array{string, string}, name: ?string, middleware: list<string>, where: array<string, string>, defaults: array<string, mixed>}> $data */
        $data = require $path;

        foreach ($data as $item) {
            $route = new Route($item['methods'], $item['uri'], $item['action']);
            $route->middleware($item['middleware']);
            $route->where($item['where']);
            $route->setDefaults($item['defaults']);
            $route->name($item['name']);
            $routes->add($route);
        }
    }
}
