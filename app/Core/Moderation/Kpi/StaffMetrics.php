<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use Flute\Core\Moderation\Contracts\StaffMetric;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxHistory;
use Flute\Core\Moderation\Kpi\Metrics\AuditMetric;
use Flute\Core\Moderation\Kpi\Metrics\PlayTime;
use Flute\Core\Players\Actor;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/** Every staff metric: the core's, one per queue and those modules declare; a key declared twice keeps the first and is logged. */
final class StaffMetrics
{
    public const PLAY = PlayTime::SECONDS_KEY;
    public const ACTIVE_DAYS = PlayTime::DAYS_KEY;
    public const SITE = 'staff.site_moderation';
    public const TAKEN = 'staff.inbox_taken';
    public const HANDLED = 'staff.inbox_handled';
    /** Records of one queue decided: `staff.handled:<queue key>`. */
    public const HANDLED_IN = 'staff.handled:';

    /** @var array<string, StaffMetric>|null */
    private ?array $all = null;

    private int $seen = 0;

    public function __construct(
        private readonly SurfaceRegistry $surfaces,
    ) {
    }

    /** @return array<string, StaffMetric> by key, the core's first */
    public function all(): array
    {
        // A module boots after something may have asked: what it declares later is read in then.
        $declared = $this->declared();
        if ($this->all !== null && count($declared) === $this->seen) {
            return $this->all;
        }
        $this->seen = count($declared);
        $out = [];
        foreach ([...self::own(), ...$this->queues(), ...$declared] as $metric) {
            $key = $metric->key();
            if (isset($out[$key])) {
                logs()->warning("Staff numbers: the metric {$key} is declared twice, the first one is kept.");

                continue;
            }
            $out[$key] = $metric;
        }

        return $this->all = $out;
    }

    public function get(string $key): ?StaffMetric
    {
        return $this->all()[$key] ?? null;
    }

    public function label(string $key): string
    {
        $metric = $this->get($key);

        return $metric === null ? $key : $metric->label();
    }

    public function unit(string $key): string
    {
        return $this->get($key)?->unit() ?? StaffMetric::COUNT;
    }

    /** Hours for time, a plain number for the rest. */
    public function format(string $key, ?int $value): string
    {
        if ($value === null) {
            return '—';
        }

        return $this->unit($key) === StaffMetric::SECONDS ? self::hours($value) : number_format($value, 0, ',', ' ');
    }

    public static function hours(int $seconds): string
    {
        return (string) __('staff_kpi.units.hours', [
            'n' => rtrim(rtrim(number_format($seconds / 3600, 1, ',', ' '), '0'), ','),
        ]);
    }

    /** Declared or removed at runtime (a module switched on or off): read again. */
    public function forget(): void
    {
        $this->all = null;
    }

    /** @return list<StaffMetric> */
    private static function own(): array
    {
        return [
            new PlayTime(false),
            new PlayTime(true),
            new AuditMetric(
                self::SITE,
                'staff_kpi.metrics.site_moderation',
                ['moderation.', 'discussion.comment.'],
                '!inbox',
            ),
            new AuditMetric(
                self::TAKEN,
                'staff_kpi.metrics.inbox_taken',
                [InboxHistory::TAKEN, InboxHistory::TAKEN_OVER],
                'inbox',
            ),
            new AuditMetric(self::HANDLED, 'staff_kpi.metrics.inbox_handled', [InboxHistory::ACTION], 'inbox'),
        ];
    }

    /** @return list<StaffMetric> one per queue of the staff workplace */
    private function queues(): array
    {
        try {
            $sources = app(Inbox::class)->sources(Actor::guest(), static fn(): bool => true);
        } catch (Throwable $e) {
            logs()->warning('Staff numbers: the queues could not be listed: ' . $e->getMessage());

            return [];
        }

        return array_map(
            static fn($source): StaffMetric => new AuditMetric(
                self::HANDLED_IN . $source->key(),
                'staff_kpi.metrics.handled_in',
                [InboxHistory::ACTION],
                'inbox',
                $source->key() . ':',
                ['queue' => (string) __($source->label())],
            ),
            $sources,
        );
    }

    /** @return list<StaffMetric> */
    private function declared(): array
    {
        $out = [];
        foreach ($this->surfaces->providersAs(SurfaceKeys::STAFF_METRIC, StaffMetric::class) as $metric) {
            $out[] = $metric;
        }

        return $out;
    }
}
