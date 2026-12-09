<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Support;

use DateTimeImmutable;
use DateTimeZone;
use Flute\Core\Support\ElapsedTime;

/**
 * Time window of a chart and its buckets: 24h → hours, 7d/30d → days, 90d → weeks, a custom range → hours (≤ 2 days),
 * days (≤ 62) or weeks. range() is unix seconds, [from, to). Buckets align in the app timezone; labels are local strings the chart kit formats per locale.
 * ponytail: hour buckets step 3600 s, so a DST switch day shows 23/25 hours
 * as 24; fine for traffic charts.
 */
final class ChartPeriod
{
    public const PRESETS = ['24h', '7d', '30d', '90d'];

    public const MAX_DAYS = 366;

    /** @var list<int>|null */
    private ?array $starts = null;

    private function __construct(
        public readonly string $key,
        public readonly DateTimeImmutable $from,
        public readonly DateTimeImmutable $to,
        public readonly string $bucket,
    ) {
    }

    public static function preset(string $key, ?DateTimeImmutable $now = null): self
    {
        $now = ( $now ?? new DateTimeImmutable('now') )->setTimezone(self::tz());

        return match ($key) {
            '24h' => new self(
                '24h',
                ElapsedTime::shift(self::hourStart($now), -23 * 3600),
                ElapsedTime::shift(self::hourStart($now), 3600),
                'hour',
            ),
            '30d' => new self(
                '30d',
                $now->setTime(0, 0)->modify('-29 days'),
                $now->setTime(0, 0)->modify('+1 day'),
                'day',
            ),
            '90d' => new self(
                '90d',
                self::weekStart($now)->modify('-12 weeks'),
                self::weekStart($now)->modify('+1 week'),
                'week',
            ),
            default => new self(
                '7d',
                $now->setTime(0, 0)->modify('-6 days'),
                $now->setTime(0, 0)->modify('+1 day'),
                'day',
            ),
        };
    }

    /** Whole days, both ends inclusive (`Y-m-d`). Null when malformed or over MAX_DAYS. */
    public static function custom(string $from, string $to): ?self
    {
        $tz = self::tz();
        $a = DateTimeImmutable::createFromFormat('!Y-m-d', $from, $tz);
        $b = DateTimeImmutable::createFromFormat('!Y-m-d', $to, $tz);
        if ($a === false || $b === false) {
            return null;
        }
        if ($b < $a) {
            [$a, $b] = [$b, $a];
        }
        // Days still to come would draw as zeros, which reads as a drop in traffic.
        $today = new DateTimeImmutable('today', $tz);
        $a = min($a, $today);
        $b = min($b, $today);
        $days = (int) $a->diff($b)->days + 1;
        if ($days > self::MAX_DAYS) {
            return null;
        }
        $end = $b->modify('+1 day');

        return match (true) {
            $days <= 2 => new self('custom', $a, $end, 'hour'),
            $days <= 62 => new self('custom', $a, $end, 'day'),
            default => new self('custom', self::weekStart($a), self::weekStart($b)->modify('+1 week'), 'week'),
        };
    }

    /**
     * Resolve `period` (+ `from`/`to` for custom) from request input, falling
     * back to $default when missing or not in $allowed.
     *
     * @param array<array-key, mixed> $input
     * @param list<string> $allowed preset keys, plus 'custom' to allow a range
     */
    public static function fromInput(array $input, array $allowed = self::PRESETS, string $default = '7d'): self
    {
        $key = is_string($input['period'] ?? null) ? $input['period'] : $default;

        if ($key === 'custom' && in_array('custom', $allowed, true)) {
            $custom = self::custom((string) ( $input['from'] ?? '' ), (string) ( $input['to'] ?? '' ));
            if ($custom !== null) {
                return $custom;
            }
        }

        return self::preset(in_array($key, $allowed, true) && $key !== 'custom' ? $key : $default);
    }

    /** Kit `x` type for the labels. */
    public function x(): string
    {
        return $this->bucket === 'hour' ? 'hour' : ( $this->bucket === 'week' ? 'week' : 'date' );
    }

    /** @return array{0: int, 1: int} unix seconds, [from, to) */
    public function range(): array
    {
        return [$this->from->getTimestamp(), $this->to->getTimestamp()];
    }

    /** @return list<string> one label per bucket */
    public function labels(): array
    {
        $format = $this->bucket === 'hour' ? 'Y-m-d\TH:i' : 'Y-m-d';

        return array_map(static fn(int $t): string => (new DateTimeImmutable('@' . $t))
            ->setTimezone(self::tz())
            ->format($format), $this->starts());
    }

    /** @return list<int> bucket start timestamps */
    public function starts(): array
    {
        if ($this->starts === null) {
            $step = match ($this->bucket) {
                'week' => '+1 week',
                default => '+1 day',
            };
            $out = [];
            $at = $this->from;
            while ($at < $this->to && count($out) < 400) {
                $out[] = $at->getTimestamp();
                $at = $this->bucket === 'hour' ? ElapsedTime::shift($at, 3600) : $at->modify($step);
            }
            $this->starts = $out;
        }

        return $this->starts;
    }

    /** Bucket index of a moment, or null outside the window. */
    public function indexOf(int $timestamp): ?int
    {
        $starts = $this->starts();
        [$from, $to] = $this->range();
        if ($starts === [] || $timestamp < $from || $timestamp >= $to) {
            return null;
        }
        $lo = 0;
        $hi = count($starts) - 1;
        while ($lo < $hi) {
            $mid = intdiv($lo + $hi + 1, 2);
            if ($starts[$mid] <= $timestamp) {
                $lo = $mid;
            } else {
                $hi = $mid - 1;
            }
        }

        return $lo;
    }

    /**
     * Group items into buckets and reduce each group; empty buckets get $empty
     * (null = "no data", drawn hatched; 0 = a real zero).
     *
     * @template T
     * @template R of int|float|null
     * @template E of int|float|null
     * @param iterable<T> $items
     * @param callable(T): int $timeOf
     * @param callable(list<T>): R $reduce
     * @param E $empty
     * @return list<R|E>
     */
    public function collect(iterable $items, callable $timeOf, callable $reduce, int|float|null $empty = null): array
    {
        $groups = [];
        foreach ($items as $item) {
            $i = $this->indexOf($timeOf($item));
            if ($i !== null) {
                $groups[$i][] = $item;
            }
        }

        $out = [];
        foreach (array_keys($this->starts()) as $i) {
            $out[] = isset($groups[$i]) ? $reduce($groups[$i]) : $empty;
        }

        return $out;
    }

    /** The window of the same length right before this one (deltas "vs previous period"). */
    public function previous(): self
    {
        $span = $this->to->getTimestamp() - $this->from->getTimestamp();

        return new self($this->key, ElapsedTime::shift($this->from, -$span), $this->from, $this->bucket);
    }

    /** The first $buckets buckets of this window. */
    public function first(int $buckets): self
    {
        $starts = $this->starts();
        $end = $starts[$buckets] ?? null;

        return $end === null
            ? $this
            : new self(
                $this->key,
                $this->from,
                ( new DateTimeImmutable('@' . $end) )->setTimezone(self::tz()),
                $this->bucket,
            );
    }

    /** @return array{period: string, from: string, to: string} */
    public function toArray(): array
    {
        return [
            'period' => $this->key,
            'from' => $this->from->format('Y-m-d'),
            'to' => ElapsedTime::shift($this->to, -1)->format('Y-m-d'),
        ];
    }

    private static function tz(): DateTimeZone
    {
        try {
            return new DateTimeZone((string) config('app.timezone', 'UTC'));
        } catch (\Throwable) {
            return new DateTimeZone('UTC');
        }
    }

    private static function hourStart(DateTimeImmutable $at): DateTimeImmutable
    {
        return $at->setTime((int) $at->format('H'), 0);
    }

    private static function weekStart(DateTimeImmutable $at): DateTimeImmutable
    {
        return $at->setTime(0, 0)->modify('-' . ( (int) $at->format('N') - 1 ) . ' days');
    }
}
