<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi\Surfaces;

use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsProviderInterface;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\Moderation\Kpi\StaffMetrics;

final class KpiSettings implements SettingsProviderInterface
{
    private const SECTION = 'staff_kpi';
    private const T = 'staff_kpi.settings.';

    /** key => [group, default, min, max] */
    private const NUMBERS = [
        'month_start' => ['period', 1, 1, 28],
        'newcomer_days' => ['rating', 7, 0, 365],
        'risk_days' => ['notices', 2, 0, 14],
        'cache_seconds' => ['rating', 300, 0, 86400],
    ];

    /** key => [group, default] */
    private const SWITCHES = [
        'per_server' => ['period', false],
        'auto_warn' => ['rating', true],
        'own_visible' => ['rating', true],
        'notify_result' => ['notices', true],
        'notify_risk' => ['notices', true],
        'notify_ready' => ['notices', true],
    ];

    public function register(SettingsRegistry $registry): void
    {
        $registry->addSection(
            SettingsSection::make(self::SECTION)
                ->label(self::T . 'title')
                ->description(self::T . 'description')
                ->icon('sl.linear.chart-square')
                ->navGroup('admin-main-settings.nav.features')
                ->order(228),
        );

        $definitions = [
            $this
                ->def('period', 'period')
                ->control('select')
                ->options([
                    'week' => self::T . 'periods.week',
                    'month' => self::T . 'periods.month',
                ])
                ->default('week'),
            $this
                ->def('week_start', 'period')
                ->control('select')
                ->options(array_combine(
                    array_map(strval(...), range(1, 7)),
                    array_map(static fn(int $d): string => self::T . 'days.' . $d, range(1, 7)),
                ))
                ->default('1'),
            $this
                ->def('roles', 'staff')
                ->control('multiselect')
                ->options(static function (): array {
                    $out = [];
                    foreach (db()
                        ->select('id', 'name')
                        ->from('roles')
                        ->orderBy('priority', 'DESC')
                        ->fetchAll() as $row) {
                        $out[(string) $row['id']] = (string) $row['name'];
                    }

                    return $out;
                })
                ->default([]),
            $this
                ->def('columns', 'rating')
                ->control('multiselect')
                ->options(static function (): array {
                    $metrics = app(StaffMetrics::class);
                    $out = [];
                    foreach (array_keys($metrics->all()) as $key) {
                        $out[$key] = $metrics->label($key);
                    }

                    return $out;
                })
                ->default([StaffMetrics::PLAY]),
            $this->def('warn_reason', 'rating')->props(['maxlength' => 200])->default(''),
            $this
                ->def('create_at', 'notices')
                ->props(['pattern' => '([01][0-9]|2[0-3]):[0-5][0-9]', 'maxlength' => 5])
                ->default('04:00'),
            $this
                ->def('risk_at', 'notices')
                ->props(['pattern' => '([01][0-9]|2[0-3]):[0-5][0-9]', 'maxlength' => 5])
                ->default('10:00'),
        ];
        foreach (self::SWITCHES as $key => [$group, $default]) {
            $definitions[] = $this->def($key, $group)->control('switch')->default($default);
        }
        foreach (self::NUMBERS as $key => [$group, $default, $min, $max]) {
            $definitions[] = $this
                ->def($key, $group)
                ->control('number')
                ->props(['min' => $min, 'max' => $max])
                ->default($default);
        }
        $registry->add(...$definitions);
    }

    private function def(string $key, string $group): SettingDefinition
    {
        return SettingDefinition::make('staff_kpi.' . $key)
            ->section(self::SECTION)
            ->input('staff_kpi_' . $key)
            ->group(self::T . 'groups.' . $group)
            ->label(self::T . $key)
            ->help(self::T . $key . '_help');
    }
}
