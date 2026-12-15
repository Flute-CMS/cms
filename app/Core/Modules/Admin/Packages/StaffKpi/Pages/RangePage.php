<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\StaffKpi\Pages;

use DateTimeImmutable;
use Flute\Admin\Packages\Server\Support\LinkSetup;
use Flute\Admin\Packages\StaffKpi\StaffKpiNav;
use Flute\Admin\Packages\StaffKpi\Support\RowsTable;
use Flute\Admin\UI\Form\Fields\DatePicker;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Moderation\Kpi\Calculator;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Moderation\Kpi\Periods;
use Flute\Core\Moderation\Kpi\Settings;
use Flute\Core\Moderation\Kpi\StaffMetrics;
use Flute\Core\Servers\ServerGroups;

/** The same table for any days, counted on the fly and kept nowhere: to look between two periods. */
final class RangePage extends Page
{
    public const TABLE = 'staff-kpi-range-rows';
    /** Daily totals of play are kept about this long; an older interval shows "no data". */
    public const MAX_DAYS = 400;

    private const T = 'staff_kpi.admin.range.';

    public function title(): string
    {
        return self::T . 'title';
    }

    public function permission(): string
    {
        return KpiPolicy::VIEW;
    }

    public function schema(PageContext $ctx): Schema
    {
        [$first, $last] = self::days($ctx);
        $server = max(0, (int) $ctx->input('server', 0));
        [$from, $to] = Periods::bounds($first, $last);
        $now = new DateTimeImmutable();
        $calculator = app(Calculator::class);
        $rows = array_values(
            $server === 0
                ? $calculator->overall($from, min($to, $now))
                : $calculator->rows($from, min($to, $now), $server),
        );
        foreach ($rows as $i => $row) {
            $rows[$i] += ['id' => $row['user'], 'decision' => null, 'comment' => null];
        }
        $servers = ['0' => (string) __(self::T . 'all_servers')];
        foreach (Server::findAll() as $s) {
            $servers[(string) $s->id] = $s->name;
        }
        $state = TableState::fromQuery($ctx->all(), self::TABLE, [], RowsTable::FILTERS);

        return Schema::make([
            Component::make('page-header', 'staff-kpi-range-header')->props([
                'title' => self::T . 'title',
                'description' => self::T . 'description',
                'back' => StaffKpiNav::LIST,
            ]),
            ...(
                OnboardingState::hintOpen('staff-kpi-play-no-link')
                && $ctx->can('admin.servers')
                && in_array(StaffMetrics::PLAY, Settings::columns(), true)
                && LinkSetup::missing()
                    ? [Component::make('hint', 'staff-kpi-play-no-link')
                        ->props([
                            'key' => 'staff-kpi-play-no-link',
                            'title' => self::T . 'no_link_title',
                            'text' => self::T . 'no_link',
                        ])
                        ->children([LinkSetup::button('staff-kpi-play-no-link-action')])]
                    : []
            ),
            Form::make('staff-kpi-range-form')
                ->action((string) url(StaffKpiNav::RANGE))
                ->method('get')
                ->dirtyGuard(false)
                ->fields([
                    Component::make('grid', 'staff-kpi-range-grid')
                        ->props(['columns' => 3])
                        ->children([
                            DatePicker::make('from', __(self::T . 'from')),
                            DatePicker::make('to', __(self::T . 'to')),
                            Select::make('server', __(self::T . 'server'))
                                ->options($servers)
                                ->groups(app(ServerGroups::class)->sections(array_keys($servers), [0])),
                        ]),
                    Component::make('button', 'staff-kpi-range-submit')->props([
                        'type' => 'submit',
                        'label' => self::T . 'show',
                    ]),
                ])
                ->bind(['from' => $first, 'to' => $last, 'server' => (string) $server]),
            Component::make('stats-strip', 'staff-kpi-range-facts')->props([
                'items' => self::strip(array_slice(PeriodPage::facts($rows), 0, 2), $rows),
            ]),
            RowsTable::make(self::TABLE, $rows, $state, false),
        ]);
    }

    /**
     * A big number slot holds a number: without norms the "met" stat shows a dash and says why under it.
     *
     * @param list<array{label: string, value: string}> $facts
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, string>>
     */
    private static function strip(array $facts, array $rows): array
    {
        if (array_filter($rows, static fn(array $r): bool => $r['met'] !== null) !== [] || !isset($facts[1])) {
            return $facts;
        }
        $facts[1] = ['value' => '—', 'hint' => $facts[1]['value']] + $facts[1];

        return $facts;
    }

    /** @return array{0: string, 1: string} the asked days, else the last seven up to today; at most {@see MAX_DAYS} */
    private static function days(PageContext $ctx): array
    {
        $today = new DateTimeImmutable('today', Periods::zone());
        $first = $today->modify('-6 days')->format('Y-m-d');
        $last = $today->format('Y-m-d');
        $day = static function (string $key, string $fallback) use ($ctx): string {
            $value = substr((string) $ctx->input($key, ''), 0, 10);
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

            return $date !== false && $date->format('Y-m-d') === $value ? $value : $fallback;
        };
        $from = $day('from', $first);
        $to = $day('to', $last);
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $earliest = (new DateTimeImmutable($to))
            ->modify('-' . ( self::MAX_DAYS - 1 ) . ' days')
            ->format('Y-m-d');

        return [max($from, $earliest), $to];
    }
}
