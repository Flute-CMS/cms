<?php

declare(strict_types = 1);

namespace Flute\Core\Scheduler\Legacy;

use Flute\Core\Scheduler\ScheduledTask;

/**
 * The fluent schedule of a 1.x job; every form compiles to the task's cron expression.
 *
 * @method self onlyOne(mixed ...$args)
 * @method self when(mixed ...$args)
 * @method self before(mixed ...$args)
 * @method self then(mixed ...$args)
 * @method self output(mixed ...$args)
 * @method self email(mixed ...$args)
 * @method self inForeground()
 */
final class LegacyJob
{
    private const WEEKDAYS = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];

    private const MONTHS = [
        'january',
        'february',
        'march',
        'april',
        'may',
        'june',
        'july',
        'august',
        'september',
        'october',
        'november',
        'december',
    ];

    public function __construct(
        private readonly ScheduledTask $task,
    ) {
    }

    public function at(string $expression): self
    {
        $this->task->cron($expression);

        return $this;
    }

    public function everyMinute(int|string|null $minute = null): self
    {
        return $this->at($minute === null ? '* * * * *' : '*/' . self::field($minute) . ' * * * *');
    }

    public function hourly(int|string $minute = 0): self
    {
        return $this->at(self::field($minute) . ' * * * *');
    }

    public function daily(int|string $hour = 0, int|string $minute = 0): self
    {
        [$hour, $minute] = self::time($hour, $minute);

        return $this->at("{$minute} {$hour} * * *");
    }

    public function weekly(int|string $weekday = 0, int|string $hour = 0, int|string $minute = 0): self
    {
        [$hour, $minute] = self::time($hour, $minute);

        return $this->at("{$minute} {$hour} * * " . self::field($weekday));
    }

    public function monthly(
        int|string $month = '*',
        int|string $day = 1,
        int|string $hour = 0,
        int|string $minute = 0,
    ): self {
        [$hour, $minute] = self::time($hour, $minute);

        return $this->at("{$minute} {$hour} " . self::field($day) . ' ' . self::field($month) . ' *');
    }

    /** `sunday(3)`, `march(5, 1, 30)` become schedules; `onlyOne()`, `then()`, `output()` and the rest do nothing. */
    public function __call(string $name, array $args): self
    {
        $weekday = array_search($name, self::WEEKDAYS, true);
        if ($weekday !== false) {
            return $this->weekly($weekday, ...$args);
        }

        $month = array_search($name, self::MONTHS, true);
        if ($month !== false) {
            return $this->monthly($month + 1, ...$args);
        }

        return $this;
    }

    /** @return array{string, string} `'HH:MM'` in the hour wins over the minute, as in 1.x */
    private static function time(int|string $hour, int|string $minute): array
    {
        if (is_string($hour) && str_contains($hour, ':')) {
            [$hour, $minute] = explode(':', $hour, 2);
        }

        return [self::field($hour), self::field($minute)];
    }

    private static function field(int|string $value): string
    {
        return is_numeric($value) ? (string) (int) $value : $value;
    }
}
