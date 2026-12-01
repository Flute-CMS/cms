<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Support;

use DateTimeImmutable;
use DateTimeZone;
use Flute\Admin\Packages\Players\Queries\PlayerListQuery;
use Flute\Admin\UI\Support\ChartPeriod;
use Flute\Admin\UI\Support\ChartRows;
use Flute\Admin\UI\Support\ChartSources;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserBlock;

/**
 * Counts per bucket for the players area charts: site signups, new player rows, bans issued.
 */
final class PlayerCharts
{
    public const PERMISSION = 'admin.users.view';

    public const SIGNUPS = 'users.signups';

    public const NEW_PLAYERS = 'players.new';

    public const BANS = 'users.bans';

    public static function register(): void
    {
        ChartSources::register(self::SIGNUPS, self::PERMISSION, static fn(ChartPeriod $period): array => self::counts(
            $period,
            self::bucketCounts(ChartRows::totals(User::class, 'createdAt', 'created_at', $period)),
            'admin.chart.metrics.signups',
        ));
        ChartSources::register(
            self::NEW_PLAYERS,
            self::PERMISSION,
            static fn(ChartPeriod $period): array => self::counts(
                $period,
                $period->collect(
                    self::newPlayerRows($period),
                    static fn(array $r): int => (int) $r['t'],
                    static fn(array $b): int => count($b),
                    0,
                ),
                'admin-players.overview.new',
            ),
        );
        ChartSources::register(self::BANS, self::PERMISSION, static fn(ChartPeriod $period): array => self::counts(
            $period,
            self::bucketCounts(ChartRows::totals(UserBlock::class, 'blockedFrom', 'blocked_from', $period)),
            'admin-players.overview.bans',
        ));
        ChartSources::describe(self::SIGNUPS, 'admin.shell.nav.community', 'admin.chart.metrics.signups', 'bar');
        ChartSources::describe(self::NEW_PLAYERS, 'admin.shell.nav.community', 'admin-players.overview.new', 'bar');
        ChartSources::describe(self::BANS, 'admin.shell.nav.community', 'admin-players.overview.bans', 'bar');
        \Flute\Admin\UI\Home\TrendWidget::add('signups', self::SIGNUPS, 'admin.chart.metrics.signups', 10);
        \Flute\Admin\UI\Home\StatWidget::add('signups', self::SIGNUPS, 'admin-home.status.signups_today', 85);
    }

    /**
     * @param list<int> $data one count per bucket
     * @return array<string, mixed>
     */
    private static function counts(ChartPeriod $period, array $data, string $name): array
    {
        return [
            'labels' => $period->labels(),
            'x' => $period->x(),
            'series' => [['name' => __($name), 'data' => $data]],
        ];
    }

    /**
     * @param list<array{count: int, ...<string, int|string|null>}> $buckets
     * @return list<int>
     */
    private static function bucketCounts(array $buckets): array
    {
        return array_map(static fn(array $b): int => $b['count'], $buckets);
    }

    /** @return list<array<string, mixed>> */
    private static function newPlayerRows(ChartPeriod $period): array
    {
        $utc = new DateTimeZone('UTC');
        $sql = 'SELECT t.created FROM ' . ( new PlayerListQuery() )->from() . ' WHERE t.created >= ? AND t.created < ?';

        try {
            /** @var list<array<string, mixed>> $created */
            $created = (array) db()
                ->query($sql, [$period->from->setTimezone($utc), $period->to->setTimezone($utc)])
                ->fetchAll();
        } catch (\Throwable $e) {
            logs()->warning($e);

            return [];
        }

        $rows = [];
        foreach ($created as $r) {
            $rows[] = ['t' => ( new DateTimeImmutable((string) $r['created'], $utc) )->getTimestamp()];
        }

        return $rows;
    }
}
