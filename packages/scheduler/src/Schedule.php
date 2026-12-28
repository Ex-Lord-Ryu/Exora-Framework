<?php

declare(strict_types=1);

namespace Exora\Scheduler;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use Exora\Queue\Job;

/**
 * Holds scheduled events and runs the ones due at a given time.
 */
class Schedule
{
    /** @var list<Event> */
    protected array $events = [];

    /**
     * @param Closure|Job|class-string<Job> $callback
     */
    public function call(Closure|Job|string $callback, ?string $expression = null): Event
    {
        $event = new Event($callback, $expression ?? '* * * * *');
        $this->events[] = $event;

        return $event;
    }

    public function command(string $command, ?string $expression = null): Event
    {
        return $this->call(static function () use ($command): void {
            passthru($command, $exit);

            if ($exit !== 0) {
                throw new \RuntimeException("Command [{$command}] exited with code {$exit}.");
            }
        }, $expression);
    }

    /**
     * @param class-string<Job>|Job $job
     */
    public function job(Job|string $job, ?string $expression = null): Event
    {
        return $this->call($job, $expression);
    }

    /**
     * @return list<Event>
     */
    public function events(): array
    {
        return $this->events;
    }

    /**
     * @return list<Event>
     */
    public function dueEvents(?DateTimeInterface $now = null): array
    {
        $now ??= new DateTimeImmutable();

        return array_values(array_filter(
            $this->events,
            static fn (Event $event): bool => $event->isDue($now),
        ));
    }

    /**
     * Run all due events. Returns the number of events run.
     */
    public function run(?DateTimeInterface $now = null): int
    {
        $count = 0;

        $failure = null;

        // One failing task does not keep the others from running.
        foreach ($this->dueEvents($now) as $event) {
            try {
                if ($event->run()) {
                    $count++;
                }
            } catch (\Throwable $e) {
                $failure ??= $e;
            }
        }

        if ($failure !== null) {
            throw $failure;
        }

        return $count;
    }
}
