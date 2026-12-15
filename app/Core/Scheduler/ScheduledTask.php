<?php

declare(strict_types = 1);

namespace Flute\Core\Scheduler;

use Cron\CronExpression;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * One recurring job registered on {@see TaskScheduler}. Fluent schedule helpers
 * all compile down to a five-field cron expression.
 */
final class ScheduledTask
{
    private string $expression = '* * * * *';

    private ?string $label = null;

    private bool $last = false;

    /** @param callable|class-string|array{class-string, string} $callback */
    public function __construct(
        public readonly string $name,
        private readonly mixed $callback,
    ) {
    }

    public function cron(string $expression): self
    {
        // Every module schedules on every request with the same few expressions: each is parsed once.
        static $valid = [];
        if (!( $valid[$expression] ??= CronExpression::isValidExpression($expression) )) {
            throw new InvalidArgumentException("Invalid cron expression for task '{$this->name}': {$expression}");
        }

        $this->expression = $expression;

        return $this;
    }

    public function everyMinute(): self
    {
        return $this->valid('* * * * *');
    }

    public function everyMinutes(int $minutes): self
    {
        $minutes = max(1, $minutes);

        return $minutes <= 59 ? $this->valid("*/{$minutes} * * * *") : $this->cron("*/{$minutes} * * * *");
    }

    public function hourly(): self
    {
        return $this->valid('0 * * * *');
    }

    public function daily(string $time = '00:00'): self
    {
        [$hour, $minute] = array_map('intval', explode(':', $time) + [1 => 0]);

        return $hour >= 0 && $hour <= 23 && $minute >= 0 && $minute <= 59
            ? $this->valid("{$minute} {$hour} * * *")
            : $this->cron("{$minute} {$hour} * * *");
    }

    private function valid(string $expression): self
    {
        $this->expression = $expression;

        return $this;
    }

    /** Runs after the other due tasks of a tick: for a task that holds the tick for most of a minute (a long poll). */
    public function last(): self
    {
        $this->last = true;

        return $this;
    }

    public function isLast(): bool
    {
        return $this->last;
    }

    /** Human label (translation key or text) shown in the admin list; defaults to the name. */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function expression(): string
    {
        return $this->expression;
    }

    public function displayLabel(): string
    {
        return $this->label ?? $this->name;
    }

    /**
     * Due when a scheduled slot passed since the last run. A missed minute
     * (cron hiccup, long previous tick) therefore runs once late instead of
     * being skipped; a never-run task waits for its first slot.
     */
    public function isDue(DateTimeImmutable $now, ?DateTimeImmutable $lastRunAt): bool
    {
        $cron = new CronExpression($this->expression);

        if ($lastRunAt === null) {
            return $cron->isDue($now);
        }

        return $cron->getPreviousRunDate($now, 0, true) > $lastRunAt;
    }

    public function nextRunAt(DateTimeImmutable $now): DateTimeImmutable
    {
        return DateTimeImmutable::createFromMutable(( new CronExpression($this->expression) )->getNextRunDate($now));
    }

    public function invoke(): void
    {
        $callback = $this->callback;

        if (is_string($callback) && class_exists($callback)) {
            $callback = app($callback);
        } elseif (is_array($callback) && is_string($callback[0] ?? null) && class_exists($callback[0])) {
            $callback = [app($callback[0]), $callback[1]];
        }

        if (!is_callable($callback)) {
            throw new \LogicException('Scheduled task callback is not callable.');
        }

        $callback();
    }
}
