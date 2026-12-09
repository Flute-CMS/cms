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
     * @return list<array{group: string, charts: list<array{name: string, title: string, type: string, config: array<string, mixed>, total: int|float|null, previous: int|float|null, previousText: ?string, parts: list<array{label: string, value: int|float|null}>}>}>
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

                // Several series of one source (income and spending) each get their own number.
                $parts = [];
                $own = array_values((array) ( $config['series'] ?? [] ));
                if (count($own) > 1 && !isset($config['total'])) {
                    foreach ($own as $series) {
                        $parts[] = [
                            'label' => (string) ( $series['name'] ?? '' ),
                            'value' => ChartSources::total(['series' => [$series]]),
                        ];
                    }
                }

                $previous = null;
                $previousText = null;
                if ($compare) {
                    $series = array_values((array) ( $config['series'] ?? [] ));
                    // Days the current window has no data for (collection stopped) are left out of the
                    // previous one too, or the gap reads as a drop.
                    $data = array_values((array) ( $series[0]['data'] ?? [] ));
                    $known = count($data);
                    while ($known > 0 && $data[$known - 1] === null) {
                        $known--;
                    }
                    $window =
                        $known > 0 && $known < count($data) && count($data) === count($period->starts())
                            ? $period->previous()->first($known)
                            : $period->previous();
                    $before = ChartSources::resolve($name, $window, $source['params'], $can) ?? [];
                    $previous = ChartSources::total($before);
                    $previousText = is_string($before['totalText'] ?? null) ? $before['totalText'] : null;
                    if (count($series) === 1 && isset($before['series'][0]['data'])) {
                        $config['series'] = [
                            $series[0],
                            [
                                'name' => __('admin-dashboard.analytics.previous'),
                                'data' => array_pad(
                                    array_values((array) $before['series'][0]['data']),
                                    count($data),
                                    null,
                                ),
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
                    'previousText' => $previousText,
                    'parts' => $parts,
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
