<?php

declare(strict_types=1);

namespace Exora\Scheduler;

use Closure;
use DateTimeInterface;
use Exora\Queue\Job;

/**
 * A single scheduled task. Supports fluent frequency methods, constraints,
 * and running either a PHP callable or a queued Job.
 */
class Event
{
    /** @var list<string> cron fields: minute hour day month weekday */
    public array $cron = ['*', '*', '*', '*', '*'];

    public ?string $description = null;

    public bool $withoutOverlapping = false;

    public bool $runInBackground = false;

    /** @var list<callable(Event): bool> */
    protected array $filters = [];

    /** @var (callable(): void)|null */
    protected $beforeCallback = null;

    /** @var (callable(): void)|null */
    protected $afterCallback = null;

    /**
     * @param Closure|Job|class-string<Job> $callback
     */
    public function __construct(
        public Closure|Job|string $callback,
        public string $expression = '* * * * *',
    ) {
        $this->cron = preg_split('/\s+/', trim($expression)) ?: ['*', '*', '*', '*', '*'];
    }

    // ---------------------------------------------------------------------
    // Frequencies
    // ---------------------------------------------------------------------

    public function everyMinute(): static
    {
        return $this->cron('* * * * *');
    }

    public function everyTwoMinutes(): static
    {
        return $this->cron('*/2 * * * *');
    }

    public function everyFiveMinutes(): static
    {
        return $this->cron('*/5 * * * *');
    }

    public function everyTenMinutes(): static
    {
        return $this->cron('*/10 * * * *');
    }

    public function everyFifteenMinutes(): static
    {
        return $this->cron('*/15 * * * *');
    }

    public function everyThirtyMinutes(): static
    {
        return $this->cron('0,30 * * * *');
    }

    public function hourly(): static
    {
        return $this->cron('0 * * * *');
    }

    public function hourlyAt(int $minute): static
    {
        return $this->cron("{$minute} * * * *");
    }

    public function daily(): static
    {
        return $this->cron('0 0 * * *');
    }

    public function dailyAt(string $time): static
    {
        [$hour, $minute] = array_pad(explode(':', $time), 2, '0');

        return $this->cron((int) $minute . ' ' . (int) $hour . ' * * *');
    }

    public function weekly(): static
    {
        return $this->cron('0 0 * * 0');
    }

    public function monthly(): static
    {
        return $this->cron('0 0 1 * *');
    }

    public function yearly(): static
    {
        return $this->cron('0 0 1 1 *');
    }

    public function cron(string $expression): static
    {
        $parts = preg_split('/\s+/', trim($expression)) ?: [];

        if (count($parts) !== 5) {
            throw new \InvalidArgumentException("Invalid cron expression [{$expression}]. Expected 5 fields.");
        }

        $this->expression = $expression;
        $this->cron = $parts;

        return $this;
    }

    public function name(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function withoutOverlapping(): static
    {
        $this->withoutOverlapping = true;

        return $this;
    }

    public function runInBackground(): static
    {
        $this->runInBackground = true;

        return $this;
    }

    public function when(callable $filter): static
    {
        $this->filters[] = $filter;

        return $this;
    }

    public function skip(callable $filter): static
    {
        $this->filters[] = static fn (self $event): bool => !$filter($event);

        return $this;
    }

    public function before(callable $callback): static
    {
        $this->beforeCallback = $callback;

        return $this;
    }

    public function after(callable $callback): static
    {
        $this->afterCallback = $callback;

        return $this;
    }

    public function isDue(DateTimeInterface $now): bool
    {
        if (!$this->matchesCron($now)) {
            return false;
        }

        foreach ($this->filters as $filter) {
            if (!$filter($this)) {
                return false;
            }
        }

        return true;
    }

    public function matchesCron(DateTimeInterface $now): bool
    {
        $fields = [
            (int) $now->format('i'),
            (int) $now->format('G'),
            (int) $now->format('j'),
            (int) $now->format('n'),
            (int) $now->format('w'),
        ];

        foreach ($this->cron as $index => $expression) {
            if (!$this->matchesField($expression, $fields[$index] ?? 0)) {
                return false;
            }
        }

        return true;
    }

    protected function matchesField(string $expression, int $value): bool
    {
        foreach (explode(',', $expression) as $segment) {
            $segment = trim($segment);

            if ($segment === '*') {
                return true;
            }

            if (str_contains($segment, '/')) {
                [$range, $step] = explode('/', $segment, 2);
                $step = (int) $step;

                if ($step <= 0) {
                    continue;
                }

                if ($range === '*') {
                    if ($value % $step === 0) {
                        return true;
                    }

                    continue;
                }

                if (str_contains($range, '-')) {
                    [$start, $end] = array_map('intval', explode('-', $range, 2));

                    if ($value >= $start && $value <= $end && ($value - $start) % $step === 0) {
                        return true;
                    }
                }

                continue;
            }

            if (str_contains($segment, '-')) {
                [$start, $end] = array_map('intval', explode('-', $segment, 2));

                if ($value >= $start && $value <= $end) {
                    return true;
                }

                continue;
            }

            if (ctype_digit($segment) && (int) $segment === $value) {
                return true;
            }
        }

        return false;
    }

    /**
     * Run the event's callback and return true when it ran, false when skipped
     * because another instance is still running (withoutOverlapping).
     */
    public function run(): bool
    {
        $lockKey = 'schedule:lock:' . sha1($this->getDescription() . '|' . $this->expression);
        $cache = $this->cache();

        if ($this->withoutOverlapping && $cache !== null && !$cache->add($lockKey, time(), 3600)) {
            return false;
        }

        if ($this->beforeCallback !== null) {
            ($this->beforeCallback)();
        }

        try {
            if ($this->callback instanceof Closure) {
                ($this->callback)();
            } elseif ($this->callback instanceof Job) {
                dispatch($this->callback);
            } else {
                $job = new $this->callback();

                if ($job instanceof Job) {
                    dispatch($job);
                } else {
                    throw new \RuntimeException("Scheduled class [{$this->callback}] must extend Job or be a Closure.");
                }
            }
        } finally {
            if ($this->withoutOverlapping && $cache !== null) {
                $cache->forget($lockKey);
            }

            if ($this->afterCallback !== null) {
                ($this->afterCallback)();
            }
        }

        return true;
    }

    protected function cache(): ?\Exora\Cache\CacheManager
    {
        $app = \Exora\Core\Application::getInstance();

        if ($app === null || !$app->has(\Exora\Cache\CacheManager::class)) {
            return null;
        }

        $cache = $app->make(\Exora\Cache\CacheManager::class);

        return $cache instanceof \Exora\Cache\CacheManager ? $cache : null;
    }

    public function getDescription(): string
    {
        if ($this->description !== null) {
            return $this->description;
        }

        if ($this->callback instanceof Closure) {
            return 'Closure';
        }

        return $this->callback instanceof Job ? $this->callback::class : (string) $this->callback;
    }
}
