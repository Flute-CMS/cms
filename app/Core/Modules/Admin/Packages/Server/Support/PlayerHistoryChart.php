<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\UI\Support\ChartPeriod;
use Flute\Core\Servers\ServerPlayerHistory;

/**
 * Chart source server.players: peaks per period; unwatched buckets are null (hatched), not zero.
 */
final class PlayerHistoryChart
{
    public const SOURCE = 'server.players';

    public const PERMISSION = 'admin.servers.view';

    public const SOURCE_ALL = 'servers.online';

    public const TREND_LABEL = 'admin.chart.metrics.online';

    public const GROUP_LABEL = 'admin.shell.nav.servers';

    /**
     * Source `servers.online`: players on all servers together — per hour the
     * sum of every server's peak, per day/week the busiest such hour.
     *
     * @param array<array-key, mixed> $params unused
     * @return array<string, mixed>
     */
    public static function online(ChartPeriod $period, array $params = []): array
    {
        $utc = new \DateTimeZone('UTC');
        try {
            $rows = db()
                ->select('hour_start', new \Cycle\Database\Injection\Fragment('SUM(peak) AS players'))
                ->from(ServerPlayerHistory::TABLE)
                ->where('hour_start', '>=', $period->from->setTimezone($utc)->format('Y-m-d H:i:s'))
                ->where('hour_start', '<', $period->to->setTimezone($utc)->format('Y-m-d H:i:s'))
                ->groupBy('hour_start')
                ->fetchAll();
        } catch (\Throwable) {
            $rows = [];
        }

        $data = $period->collect(
            (array) $rows,
            static fn(array $r): int => (int) strtotime($r['hour_start'] . ' UTC'),
            static fn(array $b): int => (int) max(0, ...array_column($b, 'players')),
        );
        $known = array_filter($data, is_int(...));

        return (
            [
                'labels' => $period->labels(),
                'x' => $period->x(),
                'series' => [['name' => __('admin-server.page.history_chart'), 'data' => $data]],
                // Online does not add up over days: the period's number is its peak.
            ] + ( $known !== [] ? ['total' => max($known)] : [] )
        );
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<string, mixed>
     */
    public static function resolve(ChartPeriod $period, array $params): array
    {
        $id = (int) ( $params['server'] ?? 0 );
        $max = max(0, min(100000, (int) ( $params['max'] ?? 0 )));
        if ($id <= 0) {
            return ['labels' => $period->labels(), 'x' => $period->x(), 'series' => []];
        }

        [$from, $to] = $period->range();
        $hours = ServerPlayerHistory::hours($id, (int) ceil(( $to - $from ) / 3600), $to - 1);

        return self::build($period, $hours, $max);
    }

    /**
     * Pure part: hourly rows → kit config with the stat row.
     *
     * @param list<array{hour: int, peak: int|null, avg: float|null}> $hours
     * @return array<string, mixed>
     */
    public static function build(ChartPeriod $period, array $hours, int $max): array
    {
        $known = array_values(array_filter($hours, static fn(array $h): bool => $h['peak'] !== null));
        $peaks = array_map(intval(...), array_column($known, 'peak'));
        $avgs = array_map(floatval(...), array_filter(array_column($known, 'avg'), static fn($v): bool => $v !== null));
        $peak = $peaks !== [] ? max($peaks) : 0;

        // 24h: the hour of day with the highest mean peak; longer periods: the
        // calendar day with the highest peak.
        $hourly = $period->bucket === 'hour';
        $groups = [];
        foreach ($known as $h) {
            $groups[date($hourly ? 'G' : 'Y-m-d', $h['hour'])][] = (int) $h['peak'];
        }
        $busiest = null;
        $best = -1.0;
        foreach ($groups as $key => $list) {
            $score = $hourly ? array_sum($list) / count($list) : max($list);
            if ($score > $best) {
                [$best, $busiest] = [$score, (string) $key];
            }
        }
        $busiestText = match (true) {
            $busiest === null || $peak === 0 => null,
            $hourly => sprintf('%02d:00', (int) $busiest),
            default => date('d.m', (int) strtotime($busiest)),
        };

        return [
            'labels' => $period->labels(),
            'x' => $period->x(),
            'max' => $max > 0 ? $max : null,
            'series' => [[
                'name' => __('admin-server.page.history_peak'),
                'data' => $period->collect(
                    $known,
                    static fn(array $h): int => $h['hour'],
                    static fn(array $group): int => (int) max(0, ...array_column($group, 'peak')),
                ),
            ]],
            'stats' => [
                [
                    'label' => __('admin-server.page.history_peak'),
                    'value' => $peak,
                    'of' => $max > 0 ? '/ ' . $max : null,
                ],
                [
                    'label' => __('admin-server.page.history_avg'),
                    'value' => $avgs !== [] ? round(array_sum($avgs) / count($avgs), 1) : 0,
                ],
                [
                    'label' => __($hourly ? 'admin-server.page.history_peak_at' : 'admin-server.page.history_peak_day'),
                    'value' => $busiestText,
                ],
                [
                    'label' => __('admin-server.page.history_coverage'),
                    'value' => count($known),
                    'of' => '/ ' . count($hours) . ' ' . __('admin-server.page.history_hours'),
                ],
            ],
        ];
    }
}
