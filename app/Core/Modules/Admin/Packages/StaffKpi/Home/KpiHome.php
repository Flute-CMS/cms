<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\StaffKpi\Home;

use DateTimeImmutable;
use Flute\Admin\Packages\StaffKpi\StaffKpiNav;
use Flute\Admin\Packages\StaffKpi\Support\RowsTable;
use Flute\Admin\UI\Home\Contracts\HomeWidgetProvider;
use Flute\Admin\UI\Home\HomeActor;
use Flute\Admin\UI\Home\HomeWidget;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\StaffPeriod;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Moderation\Kpi\Live;
use Flute\Core\Moderation\Kpi\Notifications;
use Flute\Core\Moderation\Kpi\Periods;
use Flute\Core\Moderation\Kpi\Present;

/** "N of M keep up with the norm" (met or on pace) in the status row; a finished draft waiting to be closed in "Attention". */
final class KpiHome implements HomeWidgetProvider
{
    private const T = 'staff_kpi.admin.home.';
    private const BEHIND_SHOWN = 3;

    public function widgets(HomeActor $actor): array
    {
        $team = null;
        $read = static function () use (&$team): array {
            return $team ??= array_values(app(Live::class)->team());
        };
        $waiting = null;
        $drafts = static function () use (&$waiting): array {
            return $waiting ??= array_values(
                StaffPeriod::query()
                    ->where('status', StaffPeriod::DRAFT)
                    ->where('ends_on', '<', ( new DateTimeImmutable('now', Periods::zone()) )->format('Y-m-d'))
                    ->orderBy('starts_on')
                    ->fetchAll(),
            );
        };

        return [
            HomeWidget::stat(
                'staff_kpi.status',
                KpiPolicy::VIEW,
                52,
                static fn(): bool => $read() !== [],
                static function () use ($read): Component {
                    $rows = $read();
                    $rated = array_filter($rows, static fn(array $r): bool => $r['met'] !== null);
                    $met = array_filter($rated, static fn(array $r): bool => in_array(
                        Present::live($r)[2],
                        ['met', 'pace'],
                        true,
                    ));
                    $behind = array_slice(
                        array_filter($rated, static fn(array $r): bool => in_array(
                            Present::live($r)[2],
                            ['behind', 'missed'],
                            true,
                        )),
                        0,
                        self::BEHIND_SHOWN,
                    );
                    $names = RowsTable::names(array_map(static fn(array $r): int => $r['user'], $behind));

                    return Component::make('stat-cell', 'home-stat-staff_kpi')->props([
                        'label' => self::T . 'label',
                        'value' => count($met) . ' / ' . count($rated),
                        'sub' => $names === []
                            ? (string) __(self::T . 'nobody_behind')
                            : (string) __(self::T . 'behind', ['names' => implode(', ', $names)]),
                        'subVariant' => '',
                        'empty' => $rated === [],
                    ]);
                },
            ),
            HomeWidget::attention(
                'staff_kpi.attention',
                KpiPolicy::PAYOUT,
                54,
                static fn(): bool => $drafts() !== [],
                static fn(): Component => Component::make('home-attention', 'staff-kpi-attention')->children(array_map(
                    static fn(StaffPeriod $p): Component => Component::make(
                        'attention-row',
                        'staff-kpi-attention-' . $p->id,
                    )->props([
                        'icon' => 'sl.linear.chart-square',
                        'title' => (string) __(self::T . 'waiting', ['days' => Notifications::days(
                            $p->startsOn,
                            $p->endsOn,
                        )]),
                        'desc' => (string) __(self::T . 'waiting_hint'),
                        'href' => (string) url(StaffKpiNav::period($p->id)),
                        'variant' => 'high',
                    ]),
                    $drafts(),
                )),
            ),
        ];
    }
}
