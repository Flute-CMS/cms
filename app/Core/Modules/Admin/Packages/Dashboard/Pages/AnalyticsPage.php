<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Dashboard\Pages;

use Flute\Admin\Packages\Dashboard\Queries\AnalyticsBoard;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\ChartPeriod;

/**
 * `/admin/analytics`: every chart source of any package or module, shown on one page.
 */
final class AnalyticsPage extends Page
{
    public const PERIODS = [...ChartPeriod::PRESETS, 'custom'];

    public const DEFAULT_PERIOD = '30d';

    // Core sources whose period number is not a sum; any other source says so in its config (`aggregate`).
    private const AGGREGATE = ['payments.avg_check' => 'avg', 'servers.online' => 'max'];

    public function title(): ?string
    {
        return 'admin-dashboard.analytics.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.stats';
    }

    public function schema(PageContext $ctx): Schema
    {
        $query = $ctx->all();
        $period = ChartPeriod::fromInput($query, self::PERIODS, self::DEFAULT_PERIOD);
        $compare = !empty($query['compare']);
        $state = $period->toArray() + ( $compare ? ['compare' => 1] : [] );
        if ($period->key !== 'custom') {
            unset($state['from'], $state['to']);
        }

        $groups = AnalyticsBoard::build($period, $compare);

        $header = Component::make('page-header', 'analytics-header')->props([
            'title' => 'admin-dashboard.analytics.title',
            'description' => 'admin-dashboard.analytics.description',
            'docs' => 'site/admin-home#analytics',
        ]);

        if ($groups === []) {
            return Schema::make([
                $header,
                Component::make('empty-state', 'analytics-empty')->props([
                    'title' => 'admin-dashboard.analytics.empty_title',
                    'description' => 'admin-dashboard.analytics.empty_text',
                    'icon' => 'sl.linear.chart-2',
                ]),
            ]);
        }

        $header->children([
            Component::make('button', 'analytics-export')->props([
                'label' => 'admin-dashboard.analytics.export',
                'href' => (string) url('/admin/analytics/export') . '?' . http_build_query($state),
                'variant' => 'ghost',
                'icon' => 'sl.linear.download-minimalistic',
                'download' => true,
            ]),
        ]);

        $sections = [];
        $alerts = [];
        foreach ($groups as $g => $group) {
            $cards = [];
            foreach ($group['charts'] as $chart) {
                // A source may warn about the whole page (its data stopped coming), not just its own card.
                $alert = $chart['config']['alert'] ?? null;
                if (is_array($alert) && is_string($alert['text'] ?? null)) {
                    $alerts[$alert['text']] ??= self::alert(count($alerts), $alert);
                    if (( $chart['config']['note'] ?? null ) === $alert['text']) {
                        unset($chart['config']['note']);
                    }
                }
                unset($chart['config']['alert']);
                $cards[] = Component::make('chart', 'analytics-' . $g . '-' . count($cards))->props([
                    'title' => $chart['title'],
                    'data' => ['stats' => self::stats($chart, $compare)] + $chart['config'],
                    'options' => ['type' => $chart['type'], 'height' => 220],
                    'emptyText' => __('admin.chart.empty'),
                ]);
            }
            $sections[] = Component::make('section', 'analytics-group-' . $g)
                ->props(['title' => $group['group']])
                ->children([Component::make('grid', 'analytics-grid-' . $g)
                    ->props(['columns' => 2, 'fillLast' => true])
                    ->children($cards)]);
        }

        return Schema::make([
            $header,
            Component::make('raw', 'analytics-bar')->props([
                'html' => view('admin-dashboard::analytics-bar', [
                    'period' => $period,
                    'compare' => $compare,
                    'state' => $state,
                ])->render(),
            ]),
            ...array_values($alerts),
            ...$sections,
        ]);
    }

    /** @param array{text: string, href?: string, action?: string} $alert */
    private static function alert(int $n, array $alert): Component
    {
        $component = Component::make('alert', 'analytics-alert-' . $n)->props([
            'variant' => 'warning',
            'text' => $alert['text'],
        ]);
        if (isset($alert['href'], $alert['action'])) {
            $component->children([Component::make('button', 'analytics-alert-' . $n . '-action')->props([
                'label' => $alert['action'],
                'variant' => 'secondary',
                'href' => $alert['href'],
            ])]);
        }

        return $component;
    }

    /**
     * @param array{name: string, config: array<string, mixed>, total: int|float|null, previous: int|float|null, previousText: ?string, parts: list<array{label: string, value: int|float|null}>} $chart
     * @return list<array{label: string, value: int|float|string|null, of?: string}>
     */
    private static function stats(array $chart, bool $compare): array
    {
        $total = $chart['total'];
        $previous = $chart['previous'];
        $unit = trim((string) ( $chart['config']['suffix'] ?? '' ));
        $aggregate = $chart['config']['aggregate'] ?? self::AGGREGATE[$chart['name']] ?? 'sum';
        $label = __(
            'admin-dashboard.analytics.aggregate.'
            . ( in_array($aggregate, ['sum', 'avg', 'max'], true) ? $aggregate : 'sum' ),
        );
        $text = $chart['config']['totalText'] ?? null;

        $stats = $chart['parts'] !== []
            ? $chart['parts']
            : [[
                'label' => $unit === '' ? $label : $label . ', ' . $unit,
                'value' => is_string($text) && $total !== null ? $text : $total,
            ]];
        if (!$compare) {
            return $stats;
        }

        if ($total !== null && $previous !== null && $previous != 0) {
            $change = (int) round(( ( $total - $previous ) / abs($previous) ) * 100);
            $stats[0]['of'] = ( $change > 0 ? '+' : ( $change < 0 ? '−' : '' ) ) . abs($change) . '%';
        }
        $stats[] = [
            'label' => __('admin-dashboard.analytics.previous'),
            'value' => $previous !== null && $chart['previousText'] !== null ? $chart['previousText'] : $previous,
        ];

        return $stats;
    }
}
