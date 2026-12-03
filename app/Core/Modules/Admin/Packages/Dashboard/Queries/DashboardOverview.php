<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Dashboard\Queries;

use Flute\Admin\Packages\Dashboard\Services\AttentionService;
use Flute\Admin\Packages\Dashboard\Services\Support\DashboardUserAnalytics;

/**
 * Admin UI dashboard read model. Reuses the legacy metrics and warnings so the rules stay in one place.
 */
final class DashboardOverview
{
    /**
     * User stat cards: total / active / online / new-today with trend %.
     *
     * @return list<array{key:string,label:string,value:string,icon:string,trend:?string,dir:string,base:int,series:?list<int>,seriesLabels:?list<string>}>
     */
    public function stats(): array
    {
        $metrics = cache()->callback(
            'admin_dashboard_user_metrics',
            static fn(): array => ( new DashboardUserAnalytics() )->calculateUserMetrics(),
            120,
        );

        $spark = cache()->callback(
            'admin_dashboard_user_sparkline',
            static function (): array {
                $reg = ( new DashboardUserAnalytics() )->calculateUserRegistrationData(14);

                return [
                    'data' => array_map('intval', $reg['series'][0]['data'] ?? []),
                    'labels' => array_values(array_map('strval', $reg['labels'] ?? [])),
                ];
            },
            120,
        );

        $daily = $spark['data'];
        $labels = $spark['labels'];

        $totalNow = (int) preg_replace('/\D/', '', (string) ( $metrics['total_users']['value'] ?? '0' ));
        $cumulativeTotals = [];
        if ($daily !== []) {
            $running = max(0, $totalNow - array_sum($daily));
            foreach ($daily as $count) {
                $running += $count;
                $cumulativeTotals[] = $running;
            }
        }

        $series = [
            'total_users' => $cumulativeTotals,
            'new_users_today' => $daily,
        ];

        $cards = [
            'total_users' => [
                'label' => 'admin-dashboard.metrics.total_users',
                'icon' => 'sl.linear.users-group-rounded',
            ],
            'active_users' => ['label' => 'admin-dashboard.metrics.active_users', 'icon' => 'sl.linear.user-circle'],
            'online_users' => [
                'label' => 'admin-dashboard.metrics.online_users',
                'icon' => 'sl.linear.face-scan-circle',
            ],
            'new_users_today' => [
                'label' => 'admin-dashboard.metrics.new_users_today',
                'icon' => 'sl.linear.user-plus',
            ],
        ];

        $out = [];
        foreach ($cards as $key => $meta) {
            $value = (string) ( $metrics[$key]['value'] ?? '0' );
            $diff = (float) ( $metrics[$key]['diff'] ?? 0 );

            $dir = 'flat';
            $trend = null;
            if ($diff > 0) {
                $dir = 'up';
                $trend = '+' . rtrim(rtrim(number_format($diff, 1, '.', ''), '0'), '.') . '%';
            } elseif ($diff < 0) {
                $dir = 'down';
                $trend = rtrim(rtrim(number_format($diff, 1, '.', ''), '0'), '.') . '%';
            }

            $cardSeries = $series[$key] ?? [];
            $hasSeries = count($cardSeries) >= 2 && array_sum($cardSeries) > 0;

            $out[] = [
                'key' => $key,
                'label' => $meta['label'],
                'value' => $value,
                'icon' => $meta['icon'],
                'trend' => $trend,
                'dir' => $dir,
                'base' => (int) ( $metrics[$key]['base'] ?? 0 ),
                'series' => $hasSeries ? $cardSeries : null,
                'seriesLabels' => $hasSeries && count($labels) === count($cardSeries) ? $labels : null,
            ];
        }

        return $out;
    }

    /**
     * "Needs attention" warnings, mapped to alert props.
     *
     * @return list<array{variant:string,text:string,href:string,icon:string}>
     */
    public function warnings(): array
    {
        $service = app(AttentionService::class);

        $variantMap = [
            'error' => 'danger',
            'warning' => 'warning',
            'info' => 'info',
        ];

        $alerts = [];
        foreach ($service->getItems() as $item) {
            $key = (string) ( $item['key'] ?? '' );
            $type = (string) ( $item['type'] ?? 'info' );
            $count = (int) ( $item['count'] ?? 0 );

            $text = __('admin-dashboard.attention.' . $key, ['count' => $count] + ( $item['params'] ?? [] ));
            if ($text === 'admin-dashboard.attention.' . $key) {
                $text = $key;
            }

            $alerts[] = [
                'variant' => $variantMap[$type] ?? 'info',
                'text' => $text,
                'href' => (string) ( $item['url'] ?? '' ),
                'icon' => (string) ( $item['icon'] ?? 'sl.linear.danger-triangle' ),
            ];
        }

        return $alerts;
    }
}
