<?php

declare(strict_types=1);

namespace Exora\Database\Orm;

use Closure;

/**
 * saving, saved, creating, created, updating, updated, deleting, deleted.
 *
 * Register in a service provider: Sale::created(fn (Sale $sale) => ...). A
 * listener of an "-ing" event that returns false stops the change. Changes made
 * through a query (where()->update()) load no model and fire nothing.
 */
trait HasEvents
{
    /** @var array<class-string, array<string, list<Closure>>> */
    private static array $listeners = [];

    /**
     * Methods of the observer named like events are called.
     *
     * @param class-string|object $observer
     */
    public static function observe(string|object $observer): void
    {
        $observer = is_string($observer) ? new $observer() : $observer;

        foreach (['saving', 'saved', 'creating', 'created', 'updating', 'updated', 'deleting', 'deleted'] as $event) {
            if (method_exists($observer, $event)) {
                self::listen($event, $observer->{$event}(...));
            }
        }
    }

    public static function saving(Closure $listener): void
    {
        self::listen('saving', $listener);
    }

    public static function saved(Closure $listener): void
    {
        self::listen('saved', $listener);
    }

    public static function creating(Closure $listener): void
    {
        self::listen('creating', $listener);
    }

    public static function created(Closure $listener): void
    {
        self::listen('created', $listener);
    }

    public static function updating(Closure $listener): void
    {
        self::listen('updating', $listener);
    }

    public static function updated(Closure $listener): void
    {
        self::listen('updated', $listener);
    }

    public static function deleting(Closure $listener): void
    {
        self::listen('deleting', $listener);
    }

    public static function deleted(Closure $listener): void
    {
        self::listen('deleted', $listener);
    }

    /**
     * Forget all listeners; a new application registers its own.
     */
    public static function flushEventListeners(): void
    {
        self::$listeners = [];
    }

    private static function listen(string $event, Closure $listener): void
    {
        self::$listeners[static::class][$event][] = $listener;
    }

    /**
     * False when a listener stopped it.
     */
    private function fire(string $event): bool
    {
        foreach (self::$listeners[static::class][$event] ?? [] as $listener) {
            if ($listener($this) === false && str_ends_with($event, 'ing')) {
                return false;
            }
        }

        return true;
    }
}
