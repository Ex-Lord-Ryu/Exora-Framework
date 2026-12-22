<?php

declare(strict_types=1);

namespace Exora\Http\Middleware;

use Closure;
use Exora\Core\Container\Container;
use Exora\Http\Router\RouterException;

/**
 * Executes a stack of middleware around a destination handler.
 *
 * Middleware may be:
 *  - a class name implementing MiddlewareInterface
 *  - a class name with a handle($request, $next) method (Laravel style)
 *  - a Closure($request, $next)
 */
class Pipeline
{
    protected mixed $passable = null;

    /** @var list<mixed> */
    protected array $pipes = [];

    public function __construct(protected ?Container $container = null)
    {
    }

    /**
     * @param list<mixed> $pipes
     */
    public function through(array $pipes): static
    {
        $this->pipes = $pipes;

        return $this;
    }

    public function send(mixed $passable): static
    {
        $this->passable = $passable;

        return $this;
    }

    public function then(callable $destination): mixed
    {
        $next = $destination;

        foreach (array_reverse($this->pipes) as $pipe) {
            $next = function (mixed $passable) use ($pipe, $next): mixed {
                return $this->carry($pipe, $next, $passable);
            };
        }

        return $next($this->passable);
    }

    protected function carry(mixed $pipe, callable $next, mixed $passable): mixed
    {
        $nextClosure = static function (mixed $newPassable = null) use ($next, $passable): mixed {
            return $next($newPassable ?? $passable);
        };

        if ($pipe instanceof Closure) {
            return $pipe($passable, $nextClosure);
        }

        if (is_string($pipe) && $this->container !== null && class_exists($pipe)) {
            $pipe = $this->container->make($pipe);
        }

        if (is_object($pipe) && method_exists($pipe, 'handle')) {
            return $pipe->handle($passable, $nextClosure);
        }

        throw new RouterException('Middleware [' . (is_object($pipe) ? $pipe::class : (string) $pipe) . '] is not valid.');
    }
}
