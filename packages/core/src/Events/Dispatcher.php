<?php

declare(strict_types=1);

namespace Exora\Core\Events;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\EventDispatcher\ListenerProviderInterface;
use Psr\EventDispatcher\StoppableEventInterface;

class Dispatcher implements EventDispatcherInterface, ListenerProviderInterface
{
    /** @var array<string, list<callable>> */
    protected array $listeners = [];

    public function listen(string $event, callable $listener): void
    {
        $this->listeners[$event][] = $listener;
    }

    /**
     * @return array<int|string, callable>
     */
    public function getListenersForEvent(object $event): iterable
    {
        $listeners = [];

        foreach (class_parents($event) ?: [] as $parent) {
            $listeners = [...$listeners, ...($this->listeners[$parent] ?? [])];
        }

        foreach (class_implements($event) ?: [] as $interface) {
            $listeners = [...$listeners, ...($this->listeners[$interface] ?? [])];
        }

        $listeners = [...$listeners, ...($this->listeners[$event::class] ?? [])];

        return $listeners;
    }

    public function dispatch(object $event): object
    {
        foreach ($this->getListenersForEvent($event) as $listener) {
            if ($event instanceof StoppableEventInterface && $event->isPropagationStopped()) {
                break;
            }

            $listener($event);
        }

        return $event;
    }

    /**
     * Dispatch until a listener returns a non-null value.
     */
    public function until(object $event): mixed
    {
        foreach ($this->getListenersForEvent($event) as $listener) {
            $result = $listener($event);

            if ($result !== null) {
                return $result;
            }
        }

        return null;
    }

    public function forget(string $event): void
    {
        unset($this->listeners[$event]);
    }
}
