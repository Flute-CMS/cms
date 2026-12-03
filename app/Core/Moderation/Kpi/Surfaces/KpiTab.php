<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi\Surfaces;

use Flute\Admin\Packages\StaffKpi\Surfaces\RowSurface;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Moderation\Kpi\Live;
use Flute\Core\Moderation\Kpi\Notifications;
use Flute\Core\Moderation\Kpi\Present;
use Flute\Core\Moderation\Kpi\Roster;
use Flute\Core\Moderation\Kpi\StaffMetrics;
use Flute\Core\Players\Contracts\PlayerTabProvider;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\PlayerTab;

/** "Numbers" on the admin page of a player who is or was staff: now, past periods, the trend. */
final class KpiTab implements PlayerTabProvider
{
    /** Periods shown in the table and the chart. */
    private const SHOWN = 12;

    public function getTab(Player $player): ?PlayerTab
    {
        return self::account($player) === null
            ? null
            : new PlayerTab('staff_kpi', 'staff_kpi.tab', 'sl.linear.chart-2', 64, group: PlayerTab::GROUP_MODERATION);
    }

    public function render(Player $player): mixed
    {
        $userId = self::account($player);
        if ($userId === null) {
            return '';
        }
        $viewer = user()->getCurrentUser();
        $policy = app(KpiPolicy::class);
        $rows = array_values(
            StaffPeriodRow::query()
                ->where('user_id', $userId)
                ->orderBy('period_id', 'DESC')
                ->limit(self::SHOWN)
                ->fetchAll(),
        );
        $periods = [];
        foreach ($rows === []
            ? []
            : StaffPeriod::query()
                ->where(
                    'id',
                    'IN',
                    new \Cycle\Database\Injection\Parameter(array_map(
                        static fn(StaffPeriodRow $r): int => $r->periodId,
                        $rows,
                    )),
                )
                ->fetchAll() as $period) {
            $periods[$period->id] = $period;
        }
        usort(
            $rows,
            static fn(StaffPeriodRow $a, StaffPeriodRow $b): int => (
                [
                    $periods[$b->periodId]->startsOn ?? '',
                    $b->periodId,
                ] <=> [$periods[$a->periodId]->startsOn ?? '', $a->periodId]
            ),
        );
        $live = app(Live::class)->of($userId);
        $metrics = app(StaffMetrics::class);

        $chartKeys = array_values(array_filter(
            \Flute\Core\Moderation\Kpi\Settings::columns(),
            static fn(string $k): bool => $metrics->get($k) !== null,
        ));
        $ordered = array_reverse($rows);
        $series = [];
        foreach ($chartKeys as $key) {
            $hours = $metrics->unit($key) === 'seconds';
            $series[] = [
                'name' => $metrics->label($key),
                'data' => array_map(static function (StaffPeriodRow $r) use ($key, $hours): float {
                    $value = (int) ( $r->values[$key] ?? 0 );

                    return $hours ? round($value / 3600, 1) : (float) $value;
                }, $ordered),
            ];
        }

        return (string) view('admin-staff-kpi::tab', [
            'live' => $live,
            'liveDays' => Notifications::days(...\Flute\Core\Moderation\Kpi\Periods::window()),
            'liveChecks' => $live === null ? [] : Present::checks($live['checks']),
            'liveValues' => $live === null ? [] : Present::values($live['values']),
            'rows' => array_map(static fn(StaffPeriodRow $r): array => [
                'row' => $r,
                'days' => isset($periods[$r->periodId])
                    ? Notifications::days($periods[$r->periodId]->startsOn, $periods[$r->periodId]->endsOn)
                    : '#' . $r->periodId,
                'closed' => !( $periods[$r->periodId] ?? null )?->isDraft(),
                'verdict' => Present::verdict($r->normMet, $r->skipReason),
                'decidable' => $policy->decide($viewer, $r),
            ], $rows),
            'surface' => RowSurface::ID,
            'chart' => [
                'labels' => array_map(static fn(StaffPeriodRow $r): string => isset($periods[$r->periodId])
                    ? date('d.m', (int) strtotime($periods[$r->periodId]->startsOn))
                    : '#' . $r->periodId, $ordered),
                'series' => $series,
            ],
            'group' => app(Roster::class)->groupLabel($live['group'] ?? $rows[0]->groupKey ?? ''),
        ]);
    }

    private static function account(Player $player): ?int
    {
        if (!is_admin_path() || !KpiPolicy::holds(user()->getCurrentUser(), KpiPolicy::VIEW)) {
            return null;
        }
        $userId = PlayerService::linkedUser($player)?->id;
        if ($userId === null) {
            return null;
        }

        return app(Roster::class)->isStaff($userId) || StaffPeriodRow::findOne(['userId' => $userId]) !== null
            ? $userId
            : null;
    }
}
