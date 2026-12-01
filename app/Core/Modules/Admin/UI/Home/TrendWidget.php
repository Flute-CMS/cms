<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Home;

use Flute\Admin\UI\Home\Contracts\HomeWidgetProvider;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Support\ChartPeriod;
use Flute\Admin\UI\Support\ChartSources;

/**
 * Chart cards in the home trends row. A trend shows only to viewers its source allows, and only when the last 90 days hold data.
 */
final class TrendWidget implements HomeWidgetProvider
{
    public const SLOT = 'home.trends';

    /** @var array<string, array{source: string, title: string, priority: int, chart: array<string, mixed>}> */
    private static array $trends = [];

    /** @param array<string, mixed> $chart kit options (type, height, …) */
    public static function add(string $id, string $source, string $title, int $priority, array $chart = []): void
    {
        self::$trends[$id] = ['source' => $source, 'title' => $title, 'priority' => $priority, 'chart' => $chart];
        /** @var HomeProviderRegistry $registry */
        $registry = app(HomeProviderRegistry::class);
        $registry->register(new self());
    }

    public function widgets(HomeActor $actor): array
    {
        $out = [];
        foreach (self::$trends as $id => $trend) {
            $out[] = HomeWidget::for(
                self::SLOT,
                'core.trend.' . $id,
                null,
                $trend['priority'],
                static fn(): bool => ChartSources::allowed($trend['source']) && self::hasData($trend['source']),
                static fn(): Component => Component::make('chart', 'home-trend-' . $id)->props([
                    'title' => $trend['title'],
                    'source' => $trend['source'],
                    'periods' => ['7d', '30d', '90d', 'custom'],
                    'period' => '30d',
                    'options' => $trend['chart'] + ['type' => 'bar', 'height' => 160],
                ]),
            );
        }

        return $out;
    }

    private static function hasData(string $source): bool
    {
        $cfg = ChartSources::resolve($source, ChartPeriod::preset('90d'));

        return $cfg !== null && ( ChartSources::total($cfg, 'max') ?? 0 ) > 0;
    }
}
