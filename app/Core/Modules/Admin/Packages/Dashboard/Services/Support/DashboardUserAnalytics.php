<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Dashboard\Services\Support;

use Cycle\Database\Injection\Fragment;
use DateTimeImmutable;
use Flute\Core\Database\Entities\User;
use Flute\Core\Support\ElapsedTime;

/**
 * User analytics for the dashboard: metrics, registration chart and widget data.
 */
class DashboardUserAnalytics
{
    public function __construct(
        protected TimeBucketBuilder $bucketBuilder = new TimeBucketBuilder(),
    ) {
    }

    public function calculateUserMetrics(): array
    {
        $ctx = new DashboardTimeContext();
        $appTz = $ctx->appTz;
        $dbTz = $ctx->dbTz;

        $now = $ctx->now;
        $today = $now->setTime(0, 0);
        $yesterday = $today->modify('-1 day');
        $lastWeek = $today->modify('-7 days');

        // One aggregate query for all eight metrics. Dates are server-formatted, so inlining them is injection-safe.
        $todayDb = $today->setTimezone($dbTz)->format('Y-m-d H:i:s');
        $yesterdayDb = $yesterday->setTimezone($dbTz)->format('Y-m-d H:i:s');
        $lastWeekDb = $lastWeek->setTimezone($dbTz)->format('Y-m-d H:i:s');
        $onlineThresholdDb = ElapsedTime::shift(new DateTimeImmutable('now', $appTz), -600)
            ->setTimezone($dbTz)
            ->format('Y-m-d H:i:s');

        $query = User::query()->where('isTemporary', false)->buildQuery();
        $query->columns([
            new Fragment('COUNT(*) as total_users'),
            new Fragment("SUM(CASE WHEN created_at <= '{$yesterdayDb}' THEN 1 ELSE 0 END) as total_users_yesterday"),
            new Fragment("SUM(CASE WHEN created_at > '{$todayDb}' THEN 1 ELSE 0 END) as new_users_today"),
            new Fragment(
                "SUM(CASE WHEN created_at > '{$yesterdayDb}' AND created_at <= '{$todayDb}' THEN 1 ELSE 0 END) as new_users_yesterday",
            ),
            new Fragment("SUM(CASE WHEN last_logged > '{$todayDb}' THEN 1 ELSE 0 END) as active_users"),
            new Fragment(
                "SUM(CASE WHEN last_logged > '{$yesterdayDb}' AND last_logged <= '{$todayDb}' THEN 1 ELSE 0 END) as active_users_yesterday",
            ),
            new Fragment("SUM(CASE WHEN last_logged >= '{$onlineThresholdDb}' THEN 1 ELSE 0 END) as online_users"),
            new Fragment("SUM(CASE WHEN last_logged >= '{$lastWeekDb}' THEN 1 ELSE 0 END) as online_users_last_week"),
        ]);
        $row = $query->limit(1)->fetchAll()[0] ?? [];

        $totalUsers = (int) ( $row['total_users'] ?? 0 );
        $totalUsersYesterday = (int) ( $row['total_users_yesterday'] ?? 0 );
        $newUsersToday = (int) ( $row['new_users_today'] ?? 0 );
        $newUsersYesterday = (int) ( $row['new_users_yesterday'] ?? 0 );
        $activeUsers = (int) ( $row['active_users'] ?? 0 );
        $activeUsersYesterday = (int) ( $row['active_users_yesterday'] ?? 0 );
        $onlineUsers = (int) ( $row['online_users'] ?? 0 );
        $onlineUsersLastWeek = (int) ( $row['online_users_last_week'] ?? 0 );

        $totalUsersDiff = DashboardMath::percentDiff($totalUsers, $totalUsersYesterday, false);
        $activeUsersDiff = DashboardMath::percentDiff($activeUsers, $activeUsersYesterday, false);
        $onlineUsersDiff = DashboardMath::percentDiff($onlineUsers, $onlineUsersLastWeek, false);
        $newUsersDiff = DashboardMath::percentDiff($newUsersToday, $newUsersYesterday, false);

        return [
            'total_users' => [
                'value' => number_format($totalUsers),
                'diff' => round($totalUsersDiff, 1),
                'base' => $totalUsersYesterday,
            ],
            'active_users' => [
                'value' => number_format($activeUsers),
                'diff' => round($activeUsersDiff, 1),
                'base' => $activeUsersYesterday,
            ],
            'online_users' => [
                'value' => number_format($onlineUsers),
                'diff' => round($onlineUsersDiff, 1),
                'base' => $onlineUsersLastWeek,
            ],
            'new_users_today' => [
                'value' => number_format($newUsersToday),
                'diff' => round($newUsersDiff, 1),
                'base' => $newUsersYesterday,
            ],
        ];
    }

    public function calculateUserRegistrationData(?int $userPeriodDays): array
    {
        $ctx = new DashboardTimeContext();
        $dbTz = $ctx->dbTz;

        $now = $ctx->now;
        $periodDays = $userPeriodDays ?? 365;

        $built = $this->bucketBuilder->buildBuckets($now, $periodDays, $dbTz);
        $buckets = $built['buckets'];
        $labels = $built['labels'];

        $rangeStartDt = $buckets[0]['start'];
        $rangeEndDt = $buckets[count($buckets) - 1]['end'];

        $caseFragments = [];
        foreach ($buckets as $idx => $bucket) {
            $s = $bucket['start']->format('Y-m-d H:i:s');
            $e = $bucket['end']->format('Y-m-d H:i:s');
            $caseFragments[] = new \Cycle\Database\Injection\Fragment(
                "SUM(CASE WHEN created_at >= '{$s}' AND created_at < '{$e}' THEN 1 ELSE 0 END) as cnt_{$idx}",
            );
        }

        $query = User::query()
            ->where('isTemporary', false)
            ->where('createdAt', '>=', $rangeStartDt)
            ->where('createdAt', '<', $rangeEndDt)
            ->buildQuery();

        $query->columns($caseFragments);
        $row = $query->limit(1)->fetchAll()[0] ?? [];

        $registrations = [];
        foreach ($buckets as $idx => $bucket) {
            $registrations[] = (int) ( $row["cnt_{$idx}"] ?? 0 );
        }

        return [
            'series' => [
                [
                    'name' => __('admin-dashboard.charts.new_users'),
                    'data' => $registrations,
                ],
            ],
            'labels' => $labels,
        ];
    }

    public function getDashboardWidgetData(): array
    {
        $recentUsers = User::query()->where('isTemporary', false)->orderBy('createdAt', 'DESC')->limit(5)->fetchAll();

        $connections = config('database.connections', []);
        $defaultConn = $connections['default'] ?? null;
        $dbDriver = match (true) {
            $defaultConn instanceof \Cycle\Database\Config\MySQLDriverConfig => 'MySQL',
            $defaultConn instanceof \Cycle\Database\Config\PostgresDriverConfig => 'PostgreSQL',
            $defaultConn instanceof \Cycle\Database\Config\SQLiteDriverConfig => 'SQLite',
            $defaultConn instanceof \Cycle\Database\Config\SQLServerDriverConfig => 'SQL Server',
            default => 'Unknown',
        };
        $cacheDriver = config('cache.driver', 'file');

        return [
            'recentUsers' => $recentUsers,
            'dbDriver' => $dbDriver,
            'cacheDriver' => $cacheDriver,
        ];
    }
}
