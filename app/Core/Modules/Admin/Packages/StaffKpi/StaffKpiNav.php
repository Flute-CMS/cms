<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\StaffKpi;

use Flute\Admin\UI\Schema\Component;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Players\Contracts\AdminNavProvider;
use Flute\Core\Players\Values\NavContribution;

/** One item: the team in the running period; the periods, the norms and a free interval are tabs and links from it. */
final class StaffKpiNav implements AdminNavProvider
{
    public const LIST = '/admin/staff-kpi';
    public const PERIODS = '/admin/staff-kpi/periods';
    public const RANGE = '/admin/staff-kpi/range';
    public const NORMS = '/admin/staff-kpi/norms';

    public static function tabs(): Component
    {
        return Component::make('page-tabs', 'staff-kpi-tabs')->props([
            'tabs' => [
                ['label' => 'staff_kpi.admin.tabs.team', 'href' => self::LIST, 'exact' => true],
                ['label' => 'staff_kpi.admin.tabs.periods', 'href' => self::PERIODS],
                ['label' => 'staff_kpi.admin.tabs.norms', 'href' => self::NORMS],
            ],
        ]);
    }

    public static function period(int $id): string
    {
        return self::LIST . '/' . $id;
    }

    public function navItems(): array
    {
        return [
            new NavContribution(
                'community',
                'staff_kpi',
                'staff_kpi.admin.nav',
                'sl.linear.chart-square',
                self::LIST,
                KpiPolicy::VIEW,
            ),
        ];
    }
}
