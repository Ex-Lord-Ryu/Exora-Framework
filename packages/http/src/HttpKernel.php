<?php

declare(strict_types=1);

namespace Exora\Http;

use Exora\Core\Application;
use Exora\Core\Config\Repository;
use Exora\Core\Support\Locale;
use Exora\Core\Support\Maintenance;
use Exora\Http\Exception\NotFoundHttpException;
use Exora\Http\Exception\Handler;
use Exora\Http\Exception\HttpException;
use Exora\Http\Exception\MaintenanceException;
use Exora\Http\Router\Router;
use Exora\Http\Router\RouterException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

class HttpKernel
{
    protected Handler $handler;

    /** @var list<callable(ServerRequestInterface, ResponseInterface): void> */
    protected array $terminateCallbacks = [];

    /** @var array<string, class-string> */
    protected array $middlewareAliases = [
        // Here as well, so applications made before 1.9 have it.
        'throttle' => \Exora\Auth\Middleware\ThrottleRequests::class,
    ];

    /** @var list<class-string|callable> */
    protected array $globalMiddleware = [];

    /** @var array<string, list<class-string>> */
    protected array $middlewareGroups = [];

    public function __construct(
        protected Application $app,
        protected Router $router,
        ?Handler $handler = null,
    ) {
        $this->handler = $handler ?? Handler::fromApplication($app);

        $this->router->setActionDispatcher(function (callable|array $action, ServerRequestInterface $request, array $parameters): mixed {
            return $this->dispatchAction($action, $request, $parameters);
        });
    }

    /** The configured language, before any visitor's choice. */
    private ?string $defaultLocale = null;

    /**
     * Use the language the visitor picked, if the application offers it. Done
     * before routing so error pages speak it too.
     */
    protected function applyLocale(ServerRequestInterface $request): void
    {
        $available = Locale::available();
        $config = $available === [] ? null : $this->app->make('config');

        if (!$config instanceof Repository) {
            return;
        }

        $this->defaultLocale ??= Locale::current();
        $chosen = $request->getCookieParams()[Locale::COOKIE] ?? null;
        $config->set('app.locale', in_array($chosen, $available, true) ? $chosen : $this->defaultLocale);
    }

    /**
     * Above post_max_size PHP silently empties the form and its files, which
     * would surface as a missing CSRF token ("page expired"). Say what happened.
     */
    protected function rejectOversizedForm(ServerRequestInterface $request): void
    {
        $server = $request->getServerParams();
        $type = strtolower($request->getHeaderLine('Content-Type') ?: (string) ($server['CONTENT_TYPE'] ?? ''));
        $limit = ini_parse_quantity((string) ini_get('post_max_size'));
        $length = (int) ($server['CONTENT_LENGTH'] ?? 0);
        $isForm = str_starts_with($type, 'multipart/form-data') || str_starts_with($type, 'application/x-www-form-urlencoded');

        if ($isForm && $limit > 0 && $length > $limit) {
            throw new HttpException(413, Locale::choose(
                'Data yang dikirim terlalu besar. Perkecil file lalu coba lagi.',
                'The data sent is too large. Use a smaller file and try again.',
            ));
        }
    }

    /**
     * While down, only the browser that opened the secret address gets through.
     * Returns the answer to that address, or null to carry on.
     */
    protected function maintenance(ServerRequestInterface $request): ?ResponseInterface
    {
        $maintenance = new Maintenance($this->app->basePath());

        if (!$maintenance->active()) {
            return null;
        }

        if ($maintenance->matches(trim($request->getUri()->getPath(), '/'))) {
            $secure = $request->getUri()->getScheme() === 'https' || strtolower($request->getHeaderLine('X-Forwarded-Proto')) === 'https';

            return Response::redirect('/', 302, [
                'Set-Cookie' => Maintenance::COOKIE . '=' . $maintenance->pass() . '; Path=/; Max-Age=43200; HttpOnly; SameSite=Lax' . ($secure ? '; Secure' : ''),
            ]);
        }

        $cookie = $request->getCookieParams()[Maintenance::COOKIE] ?? '';

        if (is_string($cookie) && $maintenance->passes($cookie)) {
            return null;
        }

        throw new MaintenanceException(Locale::choose(
            'Sedang dalam perbaikan. Coba lagi sebentar.',
            'Down for maintenance. Please try again shortly.',
        ), $maintenance->retry());
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $config = fn (string $key, mixed $default): mixed => $this->app->has('config') ? $this->app->config($key, $default) : $default;
        $request = TrustedProxies::apply($request, $config('app.trusted_proxies', '') ?: []);
        $cors = new Cors((array) $config('cors', []));
        $response = $cors->preflight($request) ?? $cors->apply($request, $this->dispatch($request));

        return SecurityHeaders::apply(
            $request,
            $response,
            (array) $config('security.headers', []),
            $this->app->has('config') && $this->app->isProduction() ? (int) $config('security.hsts', 31536000) : 0,
        );
    }

    protected function dispatch(ServerRequestInterface $request): ResponseInterface
    {
        // Expose the current request to helpers such as request() and inertia().
        $this->app->instance(ServerRequestInterface::class, $request);

        try {
            $this->applyLocale($request);

            $held = $this->maintenance($request);

            if ($held !== null) {
                return $held;
            }

            $this->rejectOversizedForm($request);

            [$route, $parameters] = $this->router->matchRequest($request);

            $request = $request->withAttribute('route', $route);
            $request = $request->withAttribute('route_parameters', $parameters);

            $middleware = [...$this->globalMiddleware, ...$this->resolveRouteMiddleware($route->getMiddleware())];

            $destination = function (ServerRequestInterface $req) use ($route, $parameters): ResponseInterface {
                return $this->router->runRoute($req, $route, $parameters);
            };

            $pipeline = new \Exora\Http\Middleware\Pipeline($this->app);
            $pipeline->send($request)->through($middleware);

            /** @var ResponseInterface $response */
            $response = $pipeline->then($destination);

            return $response;
        } catch (Throwable $e) {
            return $this->handler->render($request, $e);
        }
    }

    public function terminate(ServerRequestInterface $request, ResponseInterface $response): void
    {
        foreach ($this->terminateCallbacks as $callback) {
            $callback($request, $response);
        }

        $this->terminateCallbacks = [];
    }

    /**
     * @param callable(ServerRequestInterface, ResponseInterface): void $callback
     */
    public function onTerminate(callable $callback): void
    {
        $this->terminateCallbacks[] = $callback;
    }

    /**
     * @param class-string|callable $middleware
     */
    public function pushMiddleware(string|callable $middleware): void
    {
        $this->globalMiddleware[] = $middleware;
    }

    /**
     * Name a set of middleware so routes can use it, e.g. "web".
     *
     * @param list<class-string> $middleware
     */
    public function middlewareGroup(string $name, array $middleware): void
    {
        $this->middlewareGroups[$name] = $middleware;
    }

    /**
     * @param array<string, class-string> $aliases
     */
    public function aliasMiddleware(array $aliases): void
    {
        $this->middlewareAliases = array_merge($this->middlewareAliases, $aliases);
    }

    public function getRouter(): Router
    {
        return $this->router;
    }

    public function getHandler(): Handler
    {
        return $this->handler;
    }

    /**
     * @param list<string> $middleware
     * @return list<mixed>
     */
    protected function resolveRouteMiddleware(array $middleware): array
    {
        $resolved = [];

        foreach ($middleware as $item) {
            if (isset($this->middlewareGroups[$item])) {
                array_push($resolved, ...$this->middlewareGroups[$item]);
                continue;
            }

            if (class_exists($item)) {
                $resolved[] = $item;
                continue;
            }

            // Support "alias:param1,param2"
            [$alias, $params] = array_pad(explode(':', $item, 2), 2, '');
            $alias = trim($alias);
            $class = $this->middlewareAliases[$alias] ?? null;

            if ($class === null) {
                throw new RouterException("Middleware [{$item}] is not registered.");
            }

            $resolved[] = $params === '' ? $class : new $class($this->app, ...array_map('trim', explode(',', $params)));
        }

        return $resolved;
    }

    /**
     * Invoke a controller action or closure, resolving its dependencies from the
     * container and injecting the request and route parameters by name/position.
     *
     * @param callable|array<int|string, mixed> $action
     * @param array<string, string> $parameters
     */
    protected function dispatchAction(callable|array $action, ServerRequestInterface $request, array $parameters): mixed
    {
        if (is_array($action)) {
            if (!isset($action[0]) || (!is_object($action[0]) && !is_string($action[0]))) {
                throw new RouterException('Route action is not callable.');
            }

            if (is_string($action[0])) {
                $action = [$this->app->make($action[0]), is_string($action[1] ?? null) ? $action[1] : '__invoke'];
            }
        }

        $reflection = $this->reflectAction($action);
        $overrides = [];
        $positional = [];
        $castParameters = [];

        foreach ($parameters as $name => $value) {
            $castParameters[$name] = $value;
        }

        $routeParameterNames = array_keys($castParameters);

        foreach ($reflection->getParameters() as $index => $parameter) {
            $type = $parameter->getType();

            if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                $name = $type->getName();

                if ($name === ServerRequestInterface::class || $name === Request::class || $name === \Psr\Http\Message\RequestInterface::class) {
                    $overrides[$parameter->getName()] = $request;
                    continue;
                }

                if (is_subclass_of($name, FormRequest::class)) {
                    if (!$request instanceof Request) {
                        throw new RouterException("[{$name}] needs an Exora request.");
                    }

                    // Checked here, so the action never sees input that failed.
                    $form = $this->app->make($name);
                    $overrides[$parameter->getName()] = $form instanceof FormRequest
                        ? $form->resolve($request, $parameters)
                        : $form;
                    continue;
                }

                if (is_subclass_of($name, \Exora\Database\Orm\Model::class)) {
                    // By name, else by position: show(Car $vehicle) on /cars/{car}.
                    $key = array_key_exists($parameter->getName(), $parameters)
                        ? $parameter->getName()
                        : ($routeParameterNames[$index] ?? null);

                    if ($key !== null) {
                        $overrides[$parameter->getName()] = $this->bindModel($name, (string) $parameters[$key]);
                        continue;
                    }
                }
            }

            $paramName = $parameter->getName();

            if (array_key_exists($paramName, $castParameters)) {
                $overrides[$paramName] = $this->castForType($castParameters[$paramName], $parameter);
                continue;
            }

            if ($paramName === 'request' && !$parameter->isVariadic()) {
                $overrides[$paramName] = $request;
                continue;
            }

            // Positional fallback for unmatched route parameters (e.g. function ($id) vs {user}).
            if (isset($routeParameterNames[$index]) && !array_key_exists($routeParameterNames[$index], $overrides)) {
                $overrides[$paramName] = $this->castForType($castParameters[$routeParameterNames[$index]], $parameter);
            }
        }

        if (is_array($action)) {
            $target = $action[0];
            $method = is_string($action[1] ?? null) ? $action[1] : '__invoke';

            if (!is_object($target)) {
                throw new RouterException('Route action is not callable.');
            }

            return $this->app->call([$target, $method], $overrides);
        }

        return $this->app->call($action, $overrides);
    }

    /**
     * The record a route parameter names, or 404.
     *
     * @param class-string<\Exora\Database\Orm\Model> $class
     */
    protected function bindModel(string $class, string $value): \Exora\Database\Orm\Model
    {
        $model = new $class();
        $column = $model->getRouteKeyName();

        // PostgreSQL answers text in a number column with an error.
        $fits = $column !== $model->getKeyName() || !$model->getIncrementing() || preg_match('/^\d{1,18}$/D', $value) === 1;
        $found = $fits ? $class::query()->where($column, '=', $value)->first() : null;

        return $found ?? throw new \Exora\Http\Exception\NotFoundHttpException();
    }

    /**
     * @param callable|array<int|string, mixed> $action
     */
    protected function reflectAction(callable|array $action): \ReflectionFunctionAbstract
    {
        if (is_array($action)) {
            $method = $action[1] ?? '__invoke';
            $target = $action[0] ?? null;

            if (!is_object($target) && !is_string($target)) {
                throw new RouterException('Route action is not callable.');
            }

            return new \ReflectionMethod($target, is_string($method) ? $method : '__invoke');
        }

        if ($action instanceof \Closure) {
            return new \ReflectionFunction($action);
        }

        if (is_object($action)) {
            return new \ReflectionMethod($action, '__invoke');
        }

        /** @var callable-string $action */
        return new \ReflectionFunction($action);
    }

    protected function castParameter(string $value): mixed
    {
        if ($value !== '' && preg_match('/^-?\d+$/', $value) === 1) {
            $int = (int) $value;

            if ((string) $int === $value) {
                return $int;
            }
        }

        return $value;
    }

    /**
     * Cast a raw string parameter to match the declared PHP type of a target parameter.
     */
    protected function castForType(mixed $value, \ReflectionParameter $parameter): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        $type = $parameter->getType();

        if (!$type instanceof \ReflectionNamedType) {
            return $value;
        }

        // An address that does not fit the type names no page.
        return match ($type->getName()) {
            'int' => preg_match('/^-?\d+$/', $value) === 1 && abs((float) $value) < PHP_INT_MAX ? (int) $value : throw new NotFoundHttpException(),
            'float' => is_numeric($value) ? (float) $value : throw new NotFoundHttpException(),
            'bool' => in_array(strtolower($value), ['1', 'true', 'on', 'yes'], true),
            default => $value,
        };
    }
}
