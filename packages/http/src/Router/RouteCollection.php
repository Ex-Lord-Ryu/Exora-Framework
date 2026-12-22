<?php

declare(strict_types=1);

namespace Exora\Http\Router;

use Exora\Http\Exception\MethodNotAllowedHttpException;
use Exora\Http\Exception\NotFoundHttpException;
use Exora\Http\Exception\UrlGenerationException;

class RouteCollection
{
    /** @var array<string, Route> */
    protected array $routes = [];

    /** @var array<string, Route> */
    protected array $nameList = [];

    /** @var array<string, string> method|uri => route key */
    protected array $allRoutes = [];

    /** @var array<string, Route> */
    protected array $named = [];

    public function add(Route $route): Route
    {
        $key = implode('|', $route->methods()) . ' ' . $route->uri();

        if (isset($this->allRoutes[$key])) {
            throw new RouterException("Duplicate route: {$route}");
        }

        $this->routes[$key] = $route;
        $this->allRoutes[$key] = $key;
        $route->setCollection($this);

        if ($route->getName() !== null) {
            $this->addNamed($route);
        }

        return $route;
    }

    public function addNamed(Route $route): void
    {
        $name = $route->getName();

        if ($name === null) {
            return;
        }

        if (isset($this->named[$name]) && $this->named[$name] !== $route) {
            throw new RouterException("Route name [{$name}] is already registered.");
        }

        $this->named[$name] = $route;
    }

    /**
     * Find the route matching method + path.
     *
     * @return array{0: Route, 1: array<string, string>}
     */
    public function match(string $method, string $path): array
    {
        $method = strtoupper($method);
        $path = $path === '' ? '/' : $path;

        $allowed = [];

        foreach ($this->routes as $route) {
            $parameters = $route->match($path);

            if ($parameters === null) {
                continue;
            }

            if (in_array($method, $route->methods(), true)) {
                return [$route, $parameters];
            }

            // HEAD falls back to GET routes.
            if ($method === 'HEAD' && in_array('GET', $route->methods(), true)) {
                return [$route, $parameters];
            }

            foreach ($route->methods() as $m) {
                $allowed[] = $m;
            }
        }

        if ($allowed !== []) {
            $allowed = array_values(array_unique($allowed));
            sort($allowed);
            throw new MethodNotAllowedHttpException($allowed);
        }

        throw new NotFoundHttpException("Route [{$method} {$path}] not found.");
    }

    public function hasNamedRoute(string $name): bool
    {
        return isset($this->named[$name]);
    }

    public function getByName(string $name): Route
    {
        if (!isset($this->named[$name])) {
            throw new UrlGenerationException("Route [{$name}] is not defined.");
        }

        return $this->named[$name];
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function urlFor(string $name, array $parameters = []): string
    {
        return $this->getByName($name)->url($parameters);
    }

    /**
     * @return list<Route>
     */
    public function all(): array
    {
        return array_values($this->routes);
    }

    public function count(): int
    {
        return count($this->routes);
    }

    /**
     * @return array<int, array{method: string, uri: string, name: ?string, action: string, middleware: list<string>}>
     */
    public function toArray(): array
    {
        $rows = [];

        foreach ($this->routes as $route) {
            foreach ($route->methods() as $method) {
                $rows[] = [
                    'method' => $method,
                    'uri' => $route->uri(),
                    'name' => $route->getName(),
                    'action' => $route->getActionName(),
                    'middleware' => $route->getMiddleware(),
                ];
            }
        }

        return $rows;
    }

    public function clear(): void
    {
        $this->routes = [];
        $this->nameList = [];
        $this->allRoutes = [];
        $this->named = [];
    }
}
