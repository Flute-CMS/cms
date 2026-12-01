<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Dashboard\Queries;

use Flute\Admin\UI\Support\ChartPeriod;
use Flute\Admin\UI\Support\ChartSources;

/**
 * The analytics screen: every chart source the viewer may see, for one period.
 */
final class AnalyticsBoard
{
    /**
     * @param null|callable(string): bool $can
     * @return list<array{group: string, charts: list<array{name: string, title: string, type: string, config: array<string, mixed>, total: int|float|null, previous: int|float|null}>}>
     */
    public static function build(ChartPeriod $period, bool $compare = false, ?callable $can = null): array
    {
        $groups = [];
        foreach (ChartSources::described($can) as $group => $sources) {
            $charts = [];
            foreach ($sources as $name => $source) {
                $config = ChartSources::resolve($name, $period, $source['params'], $can);
                if ($config === null) {
                    continue;
                }

                $previous = null;
                if ($compare) {
                    $before = ChartSources::resolve($name, $period->previous(), $source['params'], $can) ?? [];
                    $previous = ChartSources::total($before);
                    $series = array_values((array) ( $config['series'] ?? [] ));
                    if (count($series) === 1 && isset($before['series'][0]['data'])) {
                        $config['series'] = [
                            $series[0],
                            [
                                'name' => __('admin-dashboard.analytics.previous'),
                                'data' => array_values((array) $before['series'][0]['data']),
                            ],
                        ];
                    }
                }

                $charts[] = [
                    'name' => $name,
                    'title' => $source['label'],
                    'type' => $source['type'],
                    'config' => $config,
                    'total' => ChartSources::total($config),
                    'previous' => $previous,
                ];
            }

            if ($charts !== []) {
                $groups[] = ['group' => $group, 'charts' => $charts];
            }
        }

        return $groups;
    }

    /**
     * One row per bucket of every series: group, chart, series, bucket, value.
     *
     * @param null|callable(string): bool $can
     * @return list<list<string|int|float>>
     */
    public static function rows(ChartPeriod $period, ?callable $can = null): array
    {
        $rows = [];
        foreach (self::build($period, false, $can) as $group) {
            foreach ($group['charts'] as $chart) {
                $labels = array_values((array) ( $chart['config']['labels'] ?? [] ));
                foreach ((array) ( $chart['config']['series'] ?? [] ) as $series) {
                    foreach (array_values((array) ( $series['data'] ?? [] )) as $i => $value) {
                        $rows[] = [
                            self::cell(__($group['group'])),
                            self::cell(__($chart['title'])),
                            self::cell((string) ( $series['name'] ?? '' )),
                            self::cell((string) ( $labels[$i] ?? $i )),
                            is_int($value) || is_float($value) ? $value : '',
                        ];
                    }
                }
            }
        }

        return $rows;
    }

    /** A text cell a spreadsheet will not run as a formula. */
    private static function cell(string $text): string
    {
        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'" . $text : $text;
    }
}
