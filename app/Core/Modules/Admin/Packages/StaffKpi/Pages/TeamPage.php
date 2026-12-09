<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\StaffKpi\Pages;

use DateTimeImmutable;
use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\Packages\StaffKpi\StaffKpiNav;
use Flute\Admin\Packages\StaffKpi\Support\RowsTable;
use Flute\Admin\Packages\StaffKpi\Surfaces\NormSurface;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\StaffNorm;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Moderation\Kpi\Live;
use Flute\Core\Moderation\Kpi\Norms;
use Flute\Core\Moderation\Kpi\Notifications;
use Flute\Core\Moderation\Kpi\Periods;
use Flute\Core\Moderation\Kpi\Present;
use Flute\Core\Moderation\Kpi\Roster;
use Flute\Core\Moderation\Kpi\StaffMetrics;

/** The team in the running period: who keeps the pace of their norm; with no norm yet, how the numbers work and a first norm. */
final class TeamPage extends Page
{
    public const BODY = 'staff-kpi-team';

    private const T = 'staff_kpi.admin.team.';

    /** Days whose data tells a first-time owner which metrics are alive on this site. */
    private const PROBE_DAYS = 30;

    public function title(): string
    {
        return 'staff_kpi.admin.nav';
    }

    public function permission(): string
    {
        return KpiPolicy::VIEW;
    }

    public function schema(PageContext $ctx): Schema
    {
        $manage = $ctx->can(KpiPolicy::MANAGE);
        $buttons = [
            Component::make('button', 'staff-kpi-range')->props([
                'label' => 'staff_kpi.admin.list.range',
                'href' => (string) url(StaffKpiNav::RANGE),
                'icon' => 'sl.linear.calendar',
                'variant' => 'secondary',
            ]),
        ];
        if ($ctx->can('admin.system')) {
            $buttons[] = Component::make('button', 'staff-kpi-settings')->props([
                'label' => 'staff_kpi.admin.list.settings',
                'href' => SettingsPlacement::urlOfFrom('staff_kpi', StaffKpiNav::LIST),
                'icon' => 'sl.linear.settings',
                'variant' => 'secondary',
            ]);
        }
        $live = array_values(app(Live::class)->team());
        $started = array_filter(app(Norms::class)->all(), static fn(StaffNorm $n): bool => $n->isActive) !== [];

        return Schema::make([
            Component::make('page-header', 'staff-kpi-team-header')
                ->props([
                    'title' => 'staff_kpi.admin.nav',
                    'description' => self::T . 'description',
                    'icon' => 'sl.linear.chart-square',
                    'docs' => 'users/staff-kpi',
                ])
                ->children($buttons),
            StaffKpiNav::tabs(),
            Component::make('stack', self::BODY)
                ->props(['gap' => 'lg'])
                ->children([
                    // Until the first norm is on, the starter norms lead and the period waits under them.
                    ...(
                        $started
                            ? []
                            : [Component::make('raw', 'staff-kpi-start')->props([
                                'html' => (string) view('admin-staff-kpi::start', self::start($live, $manage)),
                            ])]
                    ),
                    Component::make('raw', 'staff-kpi-board')->props([
                        'html' => (string) view('admin-staff-kpi::team', self::board($live, $manage)),
                    ]),
                ]),
        ]);
    }

    /**
     * @param list<array<string, mixed>> $live
     * @return array<string, mixed>
     */
    private static function board(array $live, bool $manage): array
    {
        [$first, $last] = Periods::window();
        $elapsed = Periods::elapsed();
        $roster = app(Roster::class);
        $names = RowsTable::names(array_map(static fn(array $r): int => (int) $r['user'], $live));
        $count = ['met' => 0, 'pace' => 0, 'behind' => 0, 'missed' => 0, 'skip' => 0];
        $groups = [];
        $unrated = [];
        foreach ($live as $row) {
            [$tone, $word, $state] = Present::live($row, $elapsed);
            $count[$state]++;
            $name = $names[$row['user']] ?? '#' . $row['user'];
            if ($row['skip'] === 'no_norm') {
                $unrated[] = $name;

                continue;
            }
            $groups[$roster->groupLabel((string) $row['group'])][] = [
                'name' => $name,
                'href' => (string) url(route('admin.players.user', ['user' => $row['user']])),
                'tone' => $tone,
                'word' => $word,
                'rank' => ['missed' => 0, 'behind' => 1, 'pace' => 2, 'skip' => 3, 'met' => 4][$state],
                'checks' => Present::checks($row['checks']),
                'reward' => (float) ( $row['norm']['reward'] ?? 0 ) > 0
                    ? number_format((float) $row['norm']['reward'], 0, ',', ' ')
                    : null,
            ];
        }
        foreach ($groups as &$rows) {
            usort($rows, static fn(array $a, array $b): int => [$a['rank'], $a['name']] <=> [$b['rank'], $b['name']]);
        }
        unset($rows);
        $end = new DateTimeImmutable($last . ' 23:59:59', Periods::zone());

        return [
            'days' => Notifications::days($first, $last),
            'left' => max(0, (int) ceil(( $end->getTimestamp() - time() ) / 86400)),
            'elapsed' => (int) round($elapsed * 100),
            'count' => $count,
            'total' => count($live),
            'groups' => $groups,
            'unrated' => $unrated,
            'normsUrl' => $manage ? (string) url(StaffKpiNav::NORMS) : null,
        ];
    }

    /**
     * @param list<array<string, mixed>> $live
     * @return array<string, mixed>
     */
    private static function start(array $live, bool $manage): array
    {
        $roster = app(Roster::class);
        $groups = [];
        foreach ($live as $row) {
            $label = $roster->groupLabel((string) $row['group']);
            $groups[$label] = ( $groups[$label] ?? 0 ) + 1;
        }
        $metrics = app(StaffMetrics::class);
        $ids = array_map(static fn(array $r): int => (int) $r['user'], $live);
        $to = new DateTimeImmutable();
        $from = $to->modify('-' . self::PROBE_DAYS . ' days');
        $alive = [];
        foreach ($metrics->all() as $key => $metric) {
            // One per queue would be a wall of chips: the sum over every queue stands for them.
            if (str_starts_with($key, StaffMetrics::HANDLED_IN)) {
                continue;
            }
            try {
                $values = $ids === [] ? [] : $metric->values($ids, $from, $to, null);
            } catch (\Throwable) {
                $values = null;
            }
            $alive[] = ['label' => $metrics->label($key), 'on' => array_filter((array) $values) !== []];
        }
        usort($alive, static fn(array $a, array $b): int => $b['on'] <=> $a['on']);

        return [
            'groups' => $groups,
            'staff' => count($live),
            'metrics' => $alive,
            'weekly' => !\Flute\Core\Moderation\Kpi\Settings::monthly(),
            'templates' => $manage ? NormSurface::templates() : [],
            'surface' => NormSurface::ID,
            'settingsUrl' => user()->can('admin.system')
                ? SettingsPlacement::urlOfFrom('staff_kpi', StaffKpiNav::LIST)
                : null,
        ];
    }
}
