<?php

declare(strict_types=1);

namespace Exora\Http\Router;

use Closure;
use Exora\Http\Exception\UrlGenerationException;

class Route
{
    public const METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

    /** @var list<string> */
    protected array $methods;

    protected string $uri;

    /** @var Closure|array<int|string, mixed> */
    protected Closure|array $action;

    protected ?string $name = null;

    protected string $namePrefix = '';

    /** @var list<string> */
    protected array $middleware = [];

    /** @var array<string, string> */
    protected array $wheres = [];

    /** @var array<string, mixed> */
    protected array $defaults = [];

    /** @var list<string> */
    protected array $parameterNames = [];

    /** @var list<bool> */
    protected array $optionalFlags = [];

    protected ?string $compiled = null;

    protected ?RouteCollection $collection = null;

    /**
     * @param list<string> $methods
     * @param Closure|array<int|string, mixed> $action
     */
    public function __construct(array $methods, string $uri, Closure|array $action)
    {
        $this->methods = array_values(array_unique(array_map('strtoupper', $methods)));
        $this->uri = '/' . trim($uri, '/');
        $this->action = $action;
    }

    /**
     * @return list<string>
     */
    public function methods(): array
    {
        return $this->methods;
    }

    public function uri(): string
    {
        return $this->uri;
    }

    /**
     * @return Closure|array<int|string, mixed>
     */
    public function action(): Closure|array
    {
        return $this->action;
    }

    public function name(?string $name = null): static
    {
        if ($name !== null) {
            $this->name = $this->namePrefix . $name;
            $this->collection?->addNamed($this);
        }

        return $this;
    }

    /**
     * @param array<string, mixed> $defaults
     */
    public function setDefaults(array $defaults): void
    {
        $this->defaults = $defaults;
    }

    public function setCollection(RouteCollection $collection): void
    {
        $this->collection = $collection;
    }

    public function namePrefix(string $prefix): static
    {
        $this->namePrefix = $prefix;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * @param string|list<string> ...$middleware
     */
    public function middleware(string|array ...$middleware): static
    {
        foreach ($middleware as $item) {
            foreach (is_array($item) ? $item : [$item] as $m) {
                $this->middleware[] = $m;
            }
        }

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getMiddleware(): array
    {
        return $this->middleware;
    }

    /**
     * @param array<string, string>|string $name
     */
    public function where(array|string $name, ?string $expression = null): static
    {
        if (is_array($name)) {
            foreach ($name as $key => $pattern) {
                $this->wheres[$key] = $pattern;
            }
        } elseif ($expression !== null) {
            $this->wheres[$name] = $expression;
        }

        return $this;
    }

    /**
     * @return array<string, string>
     */
    public function getWheres(): array
    {
        return $this->wheres;
    }

    /**
     * @param array<string, mixed> $defaults
     */
    public function defaults(array $defaults): static
    {
        $this->defaults = array_merge($this->defaults, $defaults);

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDefaults(): array
    {
        return $this->defaults;
    }

    public function getActionName(): string
    {
        if ($this->action instanceof Closure) {
            return 'Closure';
        }

        $controller = is_object($this->action[0]) ? $this->action[0]::class : $this->action[0];

        return $controller . '@' . ($this->action[1] ?? '__invoke');
    }

    /**
     * Compile the URI into a regex and cache it.
     */
    public function compile(): string
    {
        if ($this->compiled !== null) {
            return $this->compiled;
        }

        $this->parameterNames = [];
        $this->optionalFlags = [];
        $pattern = '';
        $segments = explode('/', trim($this->uri, '/'));

        foreach ($segments as $segment) {
            if ($segment === '') {
                continue;
            }

            if (preg_match('/^\{([A-Za-z_][A-Za-z0-9_]*)(\?)?\}$/', $segment, $matches)) {
                $name = $matches[1];
                $optional = ($matches[2] ?? '') === '?';
                $this->parameterNames[] = $name;
                $this->optionalFlags[] = $optional;
                $constraint = $this->wheres[$name] ?? '[^/]+';

                if ($optional) {
                    $pattern .= '(?:/(' . $constraint . '))?';
                } else {
                    $pattern .= '/(' . $constraint . ')';
                }
            } else {
                $pattern .= '/' . preg_quote($segment, '#');
            }
        }

        $pattern = $pattern === '' ? '/' : $pattern;
        $this->compiled = '#^' . $pattern . '/?$#';

        return $this->compiled;
    }

    /**
     * Match a request path against this route.
     *
     * @return array<string, string>|null parameter values when matched
     */
    public function match(string $path): ?array
    {
        $path = $path === '' ? '/' : $path;

        if (preg_match($this->compile(), $path, $matches) !== 1) {
            return null;
        }

        // "a%20b" in the address is "a b" for the controller.
        $matches = array_map('rawurldecode', $matches);
        $parameters = [];

        foreach ($this->parameterNames as $index => $name) {
            $value = $matches[$index + 1] ?? null;
            $optional = $this->optionalFlags[$index] ?? false;

            if ($value === null || $value === '') {
                if (array_key_exists($name, $this->defaults)) {
                    $parameters[$name] = (string) $this->defaults[$name];
                    continue;
                }

                if ($optional) {
                    continue;
                }

                return null;
            }

            $parameters[$name] = $value;
        }

        return $parameters;
    }

    /**
     * @return list<string>
     */
    public function parameterNames(): array
    {
        return $this->parameterNames;
    }

    /**
     * Build a URL for this route from named parameters.
     *
     * @param array<string, mixed> $parameters
     */
    public function url(array $parameters = []): string
    {
        $uri = $this->uri;
        $query = [];

        $used = [];
        $uri = preg_replace_callback('/\{([A-Za-z_][A-Za-z0-9_]*)(\?)?\}/', function (array $m) use ($parameters, &$used): string {
            $name = $m[1];
            $optional = ($m[2] ?? '') === '?';

            if (array_key_exists($name, $parameters)) {
                $used[$name] = true;
                $value = $parameters[$name];

                return match (true) {
                    $value instanceof \BackedEnum => rawurlencode((string) $value->value),
                    is_bool($value) => $value ? '1' : '0',
                    is_scalar($value), $value instanceof \Stringable => rawurlencode((string) $value),
                    default => throw new UrlGenerationException("Route parameter [{$name}] must be scalar."),
                };
            }

            if ($optional) {
                return '';
            }

            throw new UrlGenerationException("Missing required parameter [{$name}] for route [{$this->uri}].");
        }, $uri) ?? $uri;

        foreach ($parameters as $key => $value) {
            if (!isset($used[$key]) && is_scalar($value)) {
                $query[$key] = $value;
            }
        }

        $url = '/' . ltrim((string) preg_replace('#/+#', '/', $uri), '/');
        $url = rtrim($url, '/');
        $url = $url === '' ? '/' : $url;

        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        return $url;
    }

    public function __toString(): string
    {
        return implode('|', $this->methods) . ' ' . $this->uri;
    }
}
