<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Throwable;

/**
 * Hourly online-count history of a server (`server_online_hours`), fed by the heartbeats and status queries that already run.
 *
 * ponytail: the average weighs samples, not time — a Link heartbeat every 5 s
 * outweighs a 30 s list poll. Good enough for "how busy was this hour".
 */
final class ServerPlayerHistory
{
    public const TABLE = 'server_online_hours';

    private const LOOKBACK = 90 * 86400;

    /** @var array<int, ?int> server id => last sample, for this request */
    private static array $lastSamples = [];

    /** Start (unix, UTC) of the hour a moment falls in. */
    public static function bucket(int $timestamp): int
    {
        return $timestamp - ( $timestamp % 3600 );
    }

    public static function record(int $serverId, int $players, ?int $now = null): void
    {
        $players = max(0, $players);
        unset(self::$lastSamples[$serverId]);
        $hour = gmdate('Y-m-d H:i:s', self::bucket($now ?? time()));

        try {
            $updated = db()->update(
                self::TABLE,
                [
                    'peak' => new Fragment('CASE WHEN peak < ? THEN ? ELSE peak END', $players, $players),
                    'total' => new Fragment('total + ?', $players),
                    'samples' => new Fragment('samples + 1'),
                ],
                ['server_id' => $serverId, 'hour_start' => $hour],
            )->run();

            if ($updated === 0) {
                db()
                    ->insert(self::TABLE)
                    ->values([
                        'server_id' => $serverId,
                        'hour_start' => $hour,
                        'peak' => $players,
                        'total' => $players,
                        'samples' => 1,
                    ])
                    ->run();
            }
        } catch (Throwable $e) {
            // History is decoration: a lost sample (or a concurrent first insert
            // tripping the unique key) must never break a sync or a page.
            logs()->debug('server.history.write_failed', ['server' => $serverId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * The last $hours hours, oldest first; peak/avg null = no sample that hour.
     *
     * @return list<array{hour: int, peak: int|null, avg: float|null}>
     */
    public static function hours(int $serverId, int $hours = 24, ?int $now = null): array
    {
        $now ??= time();
        $from = self::bucket($now) - ( ( $hours - 1 ) * 3600 );

        try {
            $rows = db()
                ->select('hour_start', 'peak', 'total', 'samples')
                ->from(self::TABLE)
                ->where('server_id', $serverId)
                ->where('hour_start', '>=', gmdate('Y-m-d H:i:s', $from))
                ->fetchAll();
        } catch (Throwable) {
            $rows = [];
        }

        $byHour = [];
        foreach ($rows as $row) {
            $byHour[(int) strtotime($row['hour_start'] . ' UTC')] = $row;
        }

        return self::series($byHour, $now, $hours);
    }

    /**
     * Fill the window with one entry per hour. Pure, so the bucketing is testable.
     *
     * @param array<int, array{peak: int|string, total: int|string, samples: int|string}> $byHour hour start => row
     * @return list<array{hour: int, peak: int|null, avg: float|null}>
     */
    public static function series(array $byHour, int $now, int $hours): array
    {
        $last = self::bucket($now);
        $out = [];
        for ($h = $last - ( ( $hours - 1 ) * 3600 ); $h <= $last; $h += 3600) {
            $row = $byHour[$h] ?? null;
            $samples = $row !== null ? (int) $row['samples'] : 0;
            $out[] = [
                'hour' => $h,
                'peak' => $samples > 0 ? (int) $row['peak'] : null,
                'avg' => $samples > 0 ? round((int) $row['total'] / $samples, 1) : null,
            ];
        }

        return $out;
    }

    /**
     * Known hourly peaks of the last day, oldest first, as a percent of $max
     * (raw counts when $max is 0) — the header sparkline's seed.
     *
     * @return list<int>
     */
    public static function percents(int $serverId, int $max): array
    {
        $out = [];
        foreach (self::hours($serverId) as $hour) {
            if ($hour['peak'] !== null) {
                $out[] = $max > 0 ? (int) round(( $hour['peak'] / $max ) * 100) : $hour['peak'];
            }
        }

        return $out;
    }

    /** Start (unix) of the newest sampled hour in the last 90 days, null when none. */
    public static function lastSample(int $serverId, ?int $now = null): ?int
    {
        // The server page asks per tab link; a fixed $now is a test's or a report's, and a console process
        // outlives what it read: neither is remembered.
        $remember = $now === null && !is_cli();
        if ($remember && array_key_exists($serverId, self::$lastSamples)) {
            return self::$lastSamples[$serverId];
        }

        try {
            $row = db()
                ->select('hour_start')
                ->from(self::TABLE)
                ->where('server_id', $serverId)
                ->where('hour_start', '>=', gmdate('Y-m-d H:i:s', ( $now ?? time() ) - self::LOOKBACK))
                ->orderBy('hour_start', 'DESC')
                ->limit(1)
                ->fetchAll();
        } catch (Throwable) {
            return null;
        }

        $last = $row === [] ? null : (int) strtotime($row[0]['hour_start'] . ' UTC');

        if ($remember) {
            self::$lastSamples[$serverId] = $last;
        }

        return $last;
    }

    /**
     * @param list<int> $serverIds
     * @return array<int, int> newest sampled hour by server id
     */
    public static function latestByServer(array $serverIds, int $now): array
    {
        if ($serverIds === []) {
            return [];
        }

        try {
            $rows = db()
                ->select('server_id', new Fragment('MAX(hour_start) AS last_sample'))
                ->from(self::TABLE)
                ->where('server_id', 'IN', new Parameter($serverIds))
                ->where('hour_start', '>=', gmdate('Y-m-d H:i:s', $now - self::LOOKBACK))
                ->groupBy('server_id')
                ->fetchAll();
        } catch (Throwable) {
            return [];
        }

        $latest = [];
        foreach ($rows as $row) {
            $latest[(int) $row['server_id']] = (int) strtotime($row['last_sample'] . ' UTC');
        }

        return $latest;
    }

    /**
     * Narrowest chart preset that still shows the newest sample: 24h, 7d, 30d
     * or 90d; null when there is no history in 90 days.
     */
    public static function defaultPeriod(int $serverId, ?int $now = null): ?string
    {
        $last = self::lastSample($serverId, $now);
        if ($last === null) {
            return null;
        }
        $age = ( $now ?? time() ) - $last;

        return match (true) {
            $age < 86400 => '24h',
            $age < ( 7 * 86400 ) => '7d',
            $age < ( 30 * 86400 ) => '30d',
            default => '90d',
        };
    }
}
