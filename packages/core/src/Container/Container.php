<?php

declare(strict_types=1);

namespace Exora\Core\Container;

use Closure;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use Throwable;

class Container implements ContainerInterface
{
    /** @var array<string, array{concrete: Closure|string, shared: bool, scoped: bool}> */
    protected array $bindings = [];

    /** @var array<string, mixed> */
    protected array $instances = [];

    /** @var array<string, string> */
    protected array $aliases = [];

    /** @var list<string> */
    protected array $buildStack = [];

    /**
     * Cached constructor dependency plan per concrete class.
     *
     * @var array<string, list<array{name: string, class: ?string, nullable: bool, hasDefault: bool, default: mixed, variadic: bool}>>
     */
    protected array $resolved = [];

    /** @var list<string> */
    protected array $scopedKeys = [];

    /**
     * @param Closure|class-string|null $concrete
     */
    public function bind(string $abstract, Closure|string|null $concrete = null, bool $shared = false): void
    {
        unset($this->instances[$abstract]);
        $this->bindings[$abstract] = [
            'concrete' => $concrete ?? $abstract,
            'shared' => $shared,
            'scoped' => false,
        ];
    }

    /**
     * @param Closure|class-string|null $concrete
     */
    public function singleton(string $abstract, Closure|string|null $concrete = null): void
    {
        $this->bind($abstract, $concrete, true);
    }

    /**
     * Scoped bindings behave like singletons within one request/scope and are
     * discarded by forgetScopedInstances() at the end of the scope.
     *
     * @param Closure|class-string|null $concrete
     */
    public function scoped(string $abstract, Closure|string|null $concrete = null): void
    {
        $this->bind($abstract, $concrete, true);
        $this->bindings[$abstract]['scoped'] = true;
        $this->scopedKeys[] = $abstract;
    }

    public function instance(string $abstract, mixed $instance): mixed
    {
        unset($this->bindings[$abstract]);
        $this->instances[$abstract] = $instance;

        return $instance;
    }

    public function alias(string $abstract, string $alias): void
    {
        $this->aliases[$alias] = $abstract;
    }

    public function has(string $id): bool
    {
        return isset($this->bindings[$id])
            || array_key_exists($id, $this->instances)
            || isset($this->aliases[$id]);
    }

    public function get(string $id): mixed
    {
        return $this->make($id);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function make(string $abstract, array $parameters = []): mixed
    {
        $abstract = $this->getAlias($abstract);

        if ($parameters === [] && array_key_exists($abstract, $this->instances)) {
            return $this->instances[$abstract];
        }

        $binding = $this->bindings[$abstract] ?? null;

        if ($binding !== null) {
            if ($binding['shared'] && $parameters === [] && array_key_exists($abstract, $this->instances)) {
                return $this->instances[$abstract];
            }

            $object = $this->build($binding['concrete'], $parameters);

            if ($binding['shared'] && $parameters === []) {
                $this->instances[$abstract] = $object;
            }

            return $object;
        }

        if (isset($this->aliases[$abstract])) {
            return $this->make($this->aliases[$abstract], $parameters);
        }

        return $this->build($abstract, $parameters);
    }

    /**
     * Call a callable, resolving its typed dependencies from the container.
     *
     * @param callable|array<int|string, mixed>|string $callback
     * @param array<string, mixed> $parameters
     */
    public function call(callable|array|string $callback, array $parameters = []): mixed
    {
        if (is_string($callback) && str_contains($callback, '@')) {
            [$class, $method] = explode('@', $callback, 2);
            $callback = [$class, $method];
        }

        if (is_array($callback) && isset($callback[0]) && is_string($callback[0])) {
            $callback = [$this->make($callback[0]), $callback[1] ?? '__invoke'];
        }

        if (is_array($callback)) {
            $target = $callback[0] ?? null;
            $method = $callback[1] ?? null;

            if ((!is_object($target) && !is_string($target)) || !is_string($method)) {
                throw new BindingResolutionException('The given callback is not callable.');
            }

            $reflection = new ReflectionMethod($target, $method);
            $dependencies = $this->resolveParameters($reflection, $parameters);

            return $target->{$method}(...$dependencies);
        }

        if (!is_callable($callback)) {
            throw new BindingResolutionException('The given callback is not callable.');
        }

        if ($callback instanceof Closure) {
            $reflection = new ReflectionFunction($callback);
        } elseif (is_object($callback)) {
            $reflection = new ReflectionMethod($callback, '__invoke');
        } elseif (is_string($callback)) {
            $reflection = new ReflectionFunction($callback);
        } else {
            throw new BindingResolutionException('The given callback is not callable.');
        }

        $dependencies = $this->resolveParameters($reflection, $parameters);

        return $callback(...$dependencies);
    }

    public function forgetScopedInstances(): void
    {
        foreach ($this->scopedKeys as $key) {
            unset($this->instances[$key]);
        }
    }

    public function flush(): void
    {
        $this->bindings = [];
        $this->instances = [];
        $this->aliases = [];
        $this->buildStack = [];
        $this->resolved = [];
        $this->scopedKeys = [];
    }

    protected function getAlias(string $abstract): string
    {
        return $this->aliases[$abstract] ?? $abstract;
    }

    /**
     * @param Closure|string $concrete
     * @param array<string, mixed> $parameters
     */
    protected function build(Closure|string $concrete, array $parameters = []): mixed
    {
        if ($concrete instanceof Closure) {
            return $concrete($this, $parameters);
        }

        if (!class_exists($concrete)) {
            throw new BindingResolutionException("Target class [{$concrete}] does not exist.");
        }

        $reflection = new ReflectionClass($concrete);

        if (!$reflection->isInstantiable()) {
            $reason = $reflection->isInterface() ? 'an interface' : 'not instantiable';
            throw new BindingResolutionException("Target [{$concrete}] is {$reason} and cannot be instantiated.");
        }

        if (in_array($concrete, $this->buildStack, true)) {
            $chain = implode(' -> ', [...$this->buildStack, $concrete]);
            throw new CircularDependencyException("Circular dependency detected: {$chain}");
        }

        $constructor = $reflection->getConstructor();

        if ($constructor === null) {
            return $reflection->newInstance();
        }

        $this->buildStack[] = $concrete;

        try {
            $dependencies = $this->resolveParameters($constructor, $parameters);
            /** @var object $instance */
            $instance = $reflection->newInstanceArgs($dependencies);
        } catch (BindingResolutionException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new BindingResolutionException(
                "Could not instantiate [{$concrete}]: {$e->getMessage()}",
                0,
                $e,
            );
        } finally {
            array_pop($this->buildStack);
        }

        return $instance;
    }

    /**
     * @param array<string, mixed> $overrides
     * @return list<mixed>
     */
    protected function resolveParameters(ReflectionFunctionAbstract $reflection, array $overrides = []): array
    {
        $dependencies = [];

        foreach ($reflection->getParameters() as $index => $parameter) {
            if (array_key_exists($parameter->getName(), $overrides)) {
                $dependencies[] = $overrides[$parameter->getName()];
                continue;
            }

            if (array_key_exists($index, $overrides)) {
                $dependencies[] = $overrides[$index];
                continue;
            }

            $dependencies[] = $this->resolveParameter($parameter);
        }

        return $dependencies;
    }

    protected function resolveParameter(ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();

        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
            $className = $type->getName();

            if ($className === self::class || is_a($className, ContainerInterface::class, true)) {
                return $this;
            }

            if ($this->has($className) || class_exists($className)) {
                try {
                    return $this->make($className);
                } catch (BindingResolutionException $e) {
                    // An error thrown while building it is a fault to report,
                    // not a sign that nothing provides it.
                    if ($e->getPrevious() !== null) {
                        throw $e;
                    }

                    if ($parameter->isDefaultValueAvailable()) {
                        return $parameter->getDefaultValue();
                    }

                    if ($parameter->allowsNull()) {
                        return null;
                    }

                    throw $e;
                }
            }
        }

        if ($parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }

        if ($parameter->allowsNull()) {
            return null;
        }

        if ($parameter->isVariadic()) {
            return [];
        }

        $declaring = $parameter->getDeclaringClass()?->getName() ?? $parameter->getDeclaringFunction()->getName();
        throw new BindingResolutionException(
            "Unresolvable dependency [\${$parameter->getName()}] in [{$declaring}].",
        );
    }
}
