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

    /** How long the lock of a task that never reported back stays. */
    protected int $lockMinutes = 60;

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
        $this->cron($expression);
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
        if (preg_match('/^([01]?\d|2[0-3])(:[0-5]?\d)?$/', trim($time)) !== 1) {
            throw new \InvalidArgumentException("Invalid time [{$time}]. Use HH:MM.");
        }

        [$hour, $minute] = array_pad(explode(':', trim($time)), 2, '0');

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

        // A field that cannot be read would silently never run.
        foreach ($parts as $index => $part) {
            $this->values($index, $part);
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

    public function withoutOverlapping(int $minutes = 60): static
    {
        $this->withoutOverlapping = true;
        $this->lockMinutes = max(1, $minutes);

        return $this;
    }

    /**
     * @deprecated Has no effect: tasks run one after another. Dispatch a job
     *             when something must not hold the others up.
     */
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
        $moment = array_map(static fn (string $format): int => (int) $now->format($format), ['i', 'G', 'j', 'n', 'w']);
        $matches = [];

        foreach ($this->cron as $index => $field) {
            $matches[] = in_array($moment[$index], $this->values($index, $field), true);
        }

        [$minute, $hour, $day, $month, $weekday] = $matches;

        // As in cron: with both a day of the month and a weekday given, either
        // one is enough.
        $either = !str_starts_with($this->cron[2], '*') && !str_starts_with($this->cron[4], '*');

        return $minute && $hour && $month && ($either ? $day || $weekday : $day && $weekday);
    }

    /**
     * The numbers one cron field stands for.
     *
     * @return list<int>
     */
    private function values(int $index, string $field): array
    {
        [$min, $max] = [[0, 59], [0, 23], [1, 31], [1, 12], [0, 7]][$index];
        $names = match ($index) {
            3 => ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12],
            4 => ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6],
            default => [],
        };
        $number = static function (string $text) use ($names, $min, $max, $field): int {
            $value = $names[strtolower($text)] ?? (ctype_digit($text) ? (int) $text : -1);

            if ($value < $min || $value > $max) {
                throw new \InvalidArgumentException("Invalid cron field [{$field}].");
            }

            return $value;
        };
        $values = [];

        foreach (explode(',', $field) as $segment) {
            $parts = explode('/', trim($segment), 2);
            $range = $parts[0];
            $step = $parts[1] ?? null;

            if ($step !== null && (!ctype_digit($step) || (int) $step === 0)) {
                throw new \InvalidArgumentException("Invalid cron field [{$field}].");
            }

            if ($range === '*') {
                [$start, $end] = [$min, $max];
            } elseif (str_contains($range, '-')) {
                [$start, $end] = array_map($number, explode('-', $range, 2));
            } else {
                $start = $number($range);
                // "5/10": from 5 on, every 10.
                $end = $step === null ? $start : $max;
            }

            for ($value = $start; $value <= $end; $value += (int) ($step ?? 1)) {
                // Sunday is 0 and 7.
                $values[] = $index === 4 ? $value % 7 : $value;
            }
        }

        return $values;
    }

    /**
     * Run the event's callback and return true when it ran, false when skipped
     * because another instance is still running (withoutOverlapping).
     */
    public function run(): bool
    {
        $lockKey = 'schedule:lock:' . sha1($this->getDescription() . '|' . $this->expression);
        $cache = $this->cache();

        if ($this->withoutOverlapping && $cache !== null && !$cache->add($lockKey, time(), $this->lockMinutes * 60)) {
            return false;
        }

        if ($this->beforeCallback !== null) {
            try {
                ($this->beforeCallback)();
            } catch (\Throwable $e) {
                if ($this->withoutOverlapping && $cache !== null) {
                    $cache->forget($lockKey);
                }

                throw $e;
            }
        }

        // A queued job keeps the lock until the job itself is done.
        $handedOver = false;

        try {
            if ($this->callback instanceof Closure) {
                ($this->callback)();
            } else {
                $job = $this->callback instanceof Job ? clone $this->callback : new $this->callback();

                if (!$job instanceof Job) {
                    throw new \RuntimeException('Scheduled class [' . $job::class . '] must extend Job or be a Closure.');
                }

                if ($this->withoutOverlapping && $cache !== null) {
                    $job->lockKey = $lockKey;
                }

                dispatch($job);
                $handedOver = true;
            }
        } finally {
            if (!$handedOver && $this->withoutOverlapping && $cache !== null) {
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
