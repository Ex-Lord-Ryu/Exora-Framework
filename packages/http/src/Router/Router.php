<?php

declare(strict_types=1);

namespace Exora\Http\Router;

use Closure;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\Http\ResponseFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Facade-ish router. Static methods record routes; the router instance
 * resolves and dispatches them.
 */
class Router
{
    protected RouteCollection $routes;

    /** @var list<array{prefix: string, name: string, middleware: list<string>, where: array<string, string>}> */
    protected array $groupStack = [];

    /** @var array<string, class-string> */
    protected array $middlewareAliases = [];

    /** @var list<class-string|callable> */
    protected array $globalMiddleware = [];

    /** @var array<string, string> */
    protected array $patterns = [];

    /** @var (callable(callable|array<int|string, mixed>, ServerRequestInterface, array<string, string>): mixed)|null */
    protected $actionDispatcher = null;

    protected ?ResponseFactory $responseFactory = null;

    public function __construct(?RouteCollection $routes = null)
    {
        $this->routes = $routes ?? new RouteCollection();
    }

    // ---------------------------------------------------------------------
    // Registration API
    // ---------------------------------------------------------------------

    /**
     * @param Closure|array<int|string, mixed> $action
     */
    public function get(string $uri, Closure|array $action): Route
    {
        return $this->addRoute(['GET', 'HEAD'], $uri, $action);
    }

    /**
     * @param Closure|array<int|string, mixed> $action
     */
    public function post(string $uri, Closure|array $action): Route
    {
        return $this->addRoute(['POST'], $uri, $action);
    }

    /**
     * @param Closure|array<int|string, mixed> $action
     */
    public function put(string $uri, Closure|array $action): Route
    {
        return $this->addRoute(['PUT'], $uri, $action);
    }

    /**
     * @param Closure|array<int|string, mixed> $action
     */
    public function patch(string $uri, Closure|array $action): Route
    {
        return $this->addRoute(['PATCH'], $uri, $action);
    }

    /**
     * @param Closure|array<int|string, mixed> $action
     */
    public function delete(string $uri, Closure|array $action): Route
    {
        return $this->addRoute(['DELETE'], $uri, $action);
    }

    /**
     * @param Closure|array<int|string, mixed> $action
     */
    public function options(string $uri, Closure|array $action): Route
    {
        return $this->addRoute(['OPTIONS'], $uri, $action);
    }

    /**
     * @param Closure|array<int|string, mixed> $action
     */
    public function any(string $uri, Closure|array $action): Route
    {
        return $this->addRoute(Route::METHODS, $uri, $action);
    }

    /**
     * @param list<string>|string $methods
     * @param Closure|array<int|string, mixed> $action
     */
    public function match(array|string $methods, string $uri, Closure|array $action): Route
    {
        return $this->addRoute(is_array($methods) ? $methods : [$methods], $uri, $action);
    }

    /**
     * Register a RESTful resource route set.
     *
     * @param class-string $controller
     * @param array<string, mixed> $options only / except
     */
    public function resource(string $uri, string $controller, array $options = []): void
    {
        $default = [
            'index' => ['GET', ''],
            'create' => ['GET', '/create'],
            'store' => ['POST', ''],
            'show' => ['GET', '/{id}'],
            'edit' => ['GET', '/{id}/edit'],
            'update' => ['PUT', '/{id}'],
            'destroy' => ['DELETE', '/{id}'],
        ];

        $only = isset($options['only']) ? (array) $options['only'] : null;
        $except = isset($options['except']) ? (array) $options['except'] : [];

        $base = trim($uri, '/');

        foreach ($default as $action => [$method, $suffix]) {
            if ($only !== null && !in_array($action, $only, true)) {
                continue;
            }

            if (in_array($action, $except, true)) {
                continue;
            }

            $route = $this->match($method, '/' . $base . $suffix, [$controller, $action]);
            $route->name($base . '.' . $action);

            if (str_contains($suffix, '{id}')) {
                $route->where('id', '[0-9]+');
            }
        }
    }

    /**
     * Alias of resource() for API style (no create/edit).
     *
     * @param class-string $controller
     * @param array{only?: list<string>, except?: list<string>} $options
     */
    public function apiResource(string $uri, string $controller, array $options = []): void
    {
        $options['except'] = array_merge((array) ($options['except'] ?? []), ['create', 'edit']);
        $this->resource($uri, $controller, $options);
    }

    /**
     * @param callable(): void $callback
     */
    /**
     * @param array{prefix?: string, name?: string, as?: string, middleware?: list<string>, where?: array<string, string>} $attributes
     */
    public function group(array $attributes, callable $callback): void
    {
        $this->groupStack[] = [
            'prefix' => trim((string) ($attributes['prefix'] ?? ''), '/'),
            'name' => (string) ($attributes['name'] ?? $attributes['as'] ?? ''),
            'middleware' => array_values(array_map('strval', (array) ($attributes['middleware'] ?? []))),
            'where' => (array) ($attributes['where'] ?? []),
        ];

        try {
            $callback();
        } finally {
            array_pop($this->groupStack);
        }
    }

    /**
     * @param array<string, string> $patterns
     */
    /**
     * @param array<string, string> $patterns
     */
    public function pattern(array $patterns): void
    {
        foreach ($patterns as $name => $pattern) {
            $this->patterns[$name] = $pattern;
        }
    }

    /**
     * @param array<string, class-string> $aliases
     */
    public function aliasMiddleware(array $aliases): void
    {
        foreach ($aliases as $alias => $class) {
            $this->middlewareAliases[$alias] = $class;
        }
    }

    /**
     * @return class-string|null
     */
    public function resolveMiddlewareAlias(string $alias): ?string
    {
        return $this->middlewareAliases[$alias] ?? null;
    }

    /**
     * @param class-string|callable $middleware
     */
    public function pushMiddleware(string|callable $middleware): void
    {
        $this->globalMiddleware[] = $middleware;
    }

    /**
     * @return list<class-string|callable>
     */
    public function getGlobalMiddleware(): array
    {
        return $this->globalMiddleware;
    }

    /**
     * Register the routes, or read them from the cache of "route:cache".
     *
     * @param callable(): void $register
     */
    public function load(string $cache, callable $register): void
    {
        if (is_file($cache)) {
            RouteCache::load($cache, $this->routes);

            return;
        }

        $register();
    }

    public function setResponseFactory(ResponseFactory $factory): void
    {
        $this->responseFactory = $factory;
    }

    public function responseFactory(): ResponseFactory
    {
        return $this->responseFactory ??= new ResponseFactory();
    }

    /**
     * Set the dispatcher used to invoke controller actions / closures.
     * Defaults to Container::call() when a container is provided.
     */
    /**
     * @param callable(callable|array<int|string, mixed>, ServerRequestInterface, array<string, string>): mixed $dispatcher
     */
    public function setActionDispatcher(callable $dispatcher): void
    {
        $this->actionDispatcher = $dispatcher;
    }

    public function getRoutes(): RouteCollection
    {
        return $this->routes;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function url(string $name, array $parameters = []): string
    {
        return $this->routes->urlFor($name, $parameters);
    }

    // ---------------------------------------------------------------------
    // Matching / dispatch
    // ---------------------------------------------------------------------

    /**
     * Match a request to a route without invoking it.
     *
     * @return array{0: Route, 1: array<string, string>}
     */
    public function matchRequest(ServerRequestInterface $request): array
    {
        $method = $request->getMethod();

        if ($method === 'POST') {
            $override = null;

            if ($request->hasHeader('X-HTTP-Method-Override')) {
                $override = strtoupper($request->getHeaderLine('X-HTTP-Method-Override'));
            } else {
                $body = $request->getParsedBody();
                $formMethod = is_array($body) ? ($body['_method'] ?? null) : null;

                if ($request instanceof \Exora\Http\Request) {
                    $formMethod ??= $request->input('_method');
                }

                if (is_string($formMethod)) {
                    $override = strtoupper($formMethod);
                }
            }

            if ($override !== null && in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $override;
            }
        }

        return $this->routes->match($method, $this->pathOf($request));
    }

    /**
     * Run the route's action and normalize the return value into a Response.
     *
     * @param array<string, string> $parameters
     */
    public function runRoute(ServerRequestInterface $request, Route $route, array $parameters = []): ResponseInterface
    {
        $action = $route->action();

        // Closure
        if ($action instanceof Closure) {
            $result = $this->dispatchAction($action, $request, $parameters);
        } else {
            $controller = $action[0];
            $method = $action[1] ?? '__invoke';

            if (is_string($controller)) {
                // Leave resolution to the action dispatcher (container DI) when one is set.
                if ($this->actionDispatcher === null) {
                    $controller = $this->resolveController($controller);
                }
            } elseif (!is_callable([$controller, $method])) {
                throw new RouterException(
                    'Route action [' . $controller::class . '@' . $method . '] is not callable.',
                );
            }

            $result = $this->dispatchAction([$controller, $method], $request, $parameters);
        }

        return $this->toResponse($request, $result);
    }

    /**
     * @param callable|array<int|string, mixed> $action
     * @param array<string, string> $parameters
     */
    protected function dispatchAction(callable|array $action, ServerRequestInterface $request, array $parameters): mixed
    {
        if ($this->actionDispatcher !== null) {
            return ($this->actionDispatcher)($action, $request, $parameters);
        }

        if (is_array($action)) {
            $controller = $action[0] ?? null;
            $method = $action[1] ?? '__invoke';

            if (is_string($controller)) {
                $controller = $this->resolveController($controller);
            }

            if (!is_object($controller) || !is_string($method) || !is_callable([$controller, $method])) {
                throw new RouterException('Route action is not callable.');
            }

            return $controller->{$method}(...$parameters);
        }

        return $action(...$parameters);
    }

    protected function resolveController(string $controller): object
    {
        if (!class_exists($controller)) {
            throw new RouterException("Controller [{$controller}] does not exist.");
        }

        $app = \Exora\Core\Application::getInstance();

        if ($app !== null) {
            $instance = $app->make($controller);

            if (is_object($instance)) {
                return $instance;
            }
        }

        return new $controller();
    }

    public function toResponse(ServerRequestInterface $request, mixed $result): ResponseInterface
    {
        if ($result instanceof ResponseInterface) {
            return $result;
        }

        $factory = $this->responseFactory();

        if ($result === null) {
            return $factory->noContent();
        }

        if (is_array($result)) {
            return $factory->json($result);
        }

        if ($result instanceof \Exora\View\View) {
            return $factory->make($result->render());
        }

        if (is_object($result) && !$result instanceof \Stringable) {
            return $factory->json($result);
        }

        return $factory->make((string) $result);
    }

    protected function pathOf(ServerRequestInterface $request): string
    {
        $path = $request->getUri()->getPath();

        if ($path === '') {
            return '/';
        }

        $path = '/' . trim($path, '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }

    /**
     * @param list<string>|string $methods
     * @param Closure|array<int|string, mixed> $action
     */
    protected function addRoute(array|string $methods, string $uri, Closure|array $action): Route
    {
        $methods = is_array($methods) ? $methods : [$methods];

        [$prefix, $namePrefix, $middleware, $where] = $this->groupAttributes();

        $uri = '/' . trim($prefix . '/' . trim($uri, '/'), '/');

        // Normalise controller array action: [Controller::class, 'method']
        if (is_array($action)) {
            $action = array_values($action);

            if (count($action) === 1) {
                $action = [$action[0], '__invoke'];
            }
        }

        $route = new Route($methods, $uri, $action);
        $route->middleware($middleware);

        if ($namePrefix !== '') {
            $route->namePrefix($namePrefix);
        }

        $route->where(array_merge($this->patterns, $where));

        return $this->routes->add($route);
    }

    /**
     * @return array{0: string, 1: string, 2: list<string>, 3: array<string, string>}
     */
    protected function groupAttributes(): array
    {
        $prefix = '';
        $name = '';
        $middleware = [];
        $where = [];

        foreach ($this->groupStack as $group) {
            if ($group['prefix'] !== '') {
                $prefix .= '/' . $group['prefix'];
            }

            if ($group['name'] !== '') {
                $name .= rtrim($group['name'], '.') . '.';
            }

            $middleware = [...$middleware, ...$group['middleware']];
            $where = array_merge($where, $group['where']);
        }

        return [trim($prefix, '/'), $name, $middleware, $where];
    }
}
