<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Home;

use Flute\Admin\UI\Home\Contracts\HomeWidgetProvider;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Support\ChartPeriod;
use Flute\Admin\UI\Support\ChartSources;

final class StatWidget implements HomeWidgetProvider
{
    /** @var array<string, array{source: string, label: string, priority: int, good: string}> */
    private static array $stats = [];

    public static function add(string $id, string $source, string $label, int $priority, string $good = 'up'): void
    {
        self::$stats[$id] = ['source' => $source, 'label' => $label, 'priority' => $priority, 'good' => $good];
        /** @var HomeProviderRegistry $registry */
        $registry = app(HomeProviderRegistry::class);
        $registry->register(new self());
    }

    public function widgets(HomeActor $actor): array
    {
        $out = [];
        foreach (self::$stats as $id => $stat) {
            $out[] = HomeWidget::stat(
                'core.stat.' . $id,
                null,
                $stat['priority'],
                static fn(): bool => ChartSources::allowed($stat['source']),
                static fn(): Component => self::cell($id, $stat),
            );
        }

        return $out;
    }

    /** @param array{source: string, label: string, priority: int, good: string} $stat */
    private static function cell(string $id, array $stat): Component
    {
        $day = ChartPeriod::preset('24h');
        $cfg = ChartSources::resolve($stat['source'], $day) ?? [];
        $value = ChartSources::total($cfg) ?? 0;
        $prevCfg = ChartSources::resolve($stat['source'], $day->previous()) ?? [];
        $prev = ChartSources::total($prevCfg);

        $unit = (string) ( $cfg['suffix'] ?? '' );
        // ponytail: day-over-day % on community volumes is noise (-100% after one sale), so the
        // change is an absolute, uncoloured delta ("−550 FC"); no change = no line.
        $diff = $prev !== null ? $value - $prev : 0;
        $delta = $diff != 0
            ? ( $diff > 0 ? '+' : '−' ) . self::format(abs($diff)) . ( $unit !== '' ? ' ' . $unit : '' )
            : null;

        $week = ChartSources::resolve($stat['source'], ChartPeriod::preset('7d')) ?? [];
        $series = array_values(array_map('floatval', (array) ( $week['series'][0]['data'] ?? [] )));

        return Component::make('stat-cell', 'home-stat-' . $id)->props([
            'label' => $stat['label'],
            'value' => self::format($value),
            'unit' => $unit,
            'hint' => $delta !== null ? $delta . ' ' . __('admin-home.status.vs_yesterday') : null,
            'empty' => (float) $value <= 0 && ( $series === [] || max($series) <= 0 ),
        ]);
    }

    private static function format(int|float $n): string
    {
        return is_float($n) && floor($n) !== $n ? number_format($n, 2, '.', ' ') : number_format((int) $n, 0, '.', ' ');
    }
}
