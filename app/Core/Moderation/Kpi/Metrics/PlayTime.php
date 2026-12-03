<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi\Metrics;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Moderation\Contracts\StaffMetric;
use Flute\Core\Moderation\UserLookup;
use Flute\Core\Players\PlayerPresence;

/**
 * Time on servers and days with any of it, out of the core's play sessions of each staff member's game
 * account. Without a single session on the servers in the interval (no game plugin) it is "no data", not zero.
 */
final class PlayTime implements StaffMetric
{
    public const SECONDS_KEY = 'staff.play_seconds';
    public const DAYS_KEY = 'staff.active_days';

    public function __construct(
        private readonly bool $days,
    ) {
    }

    public function key(): string
    {
        return $this->days ? self::DAYS_KEY : self::SECONDS_KEY;
    }

    public function label(): string
    {
        return (string) __('staff_kpi.metrics.' . ( $this->days ? 'active_days' : 'play_seconds' ));
    }

    public function unit(): string
    {
        return $this->days ? self::COUNT : self::SECONDS;
    }

    public function values(array $userIds, DateTimeImmutable $from, DateTimeImmutable $to, ?array $serverIds): ?array
    {
        if (!self::kept($from, $to, $serverIds)) {
            return null;
        }
        $players = array_flip(app(UserLookup::class)->playerIds($userIds));
        if ($players === []) {
            return [];
        }
        $presence = app(PlayerPresence::class);
        $out = [];
        if (!$this->days) {
            foreach ($serverIds ?? [null] as $serverId) {
                foreach ($presence->timeForPlayers(
                    array_keys($players),
                    $from,
                    $to,
                    $serverId,
                ) as $playerId => $seconds) {
                    $out[$players[$playerId]] = ( $out[$players[$playerId]] ?? 0 ) + $seconds;
                }
            }

            return $out;
        }
        $query = db()
            ->select('player_id', 'day')
            ->from('player_daily_time')
            ->where('player_id', 'IN', new Parameter(array_keys($players)))
            ->where('day', '>=', $from->format('Y-m-d'))
            ->where('day', '<', $to->format('Y-m-d'))
            ->where('seconds', '>', 0);
        if ($serverIds !== null) {
            $query->where('server_id', 'IN', new Parameter($serverIds));
        }
        $seen = [];
        foreach ($query->fetchAll() as $row) {
            $seen[(int) $row['player_id']][(string) $row['day']] = true;
        }
        foreach ($seen as $playerId => $days) {
            $out[$players[$playerId]] = count($days);
        }

        return $out;
    }

    /** @param list<int>|null $servers */
    private static function kept(DateTimeImmutable $from, DateTimeImmutable $to, ?array $servers): bool
    {
        $query = db()
            ->select('id')
            ->from('player_daily_time')
            ->where('day', '>=', $from->format('Y-m-d'))
            ->where('day', '<', $to->format('Y-m-d'));
        if ($servers !== null) {
            $query->where('server_id', 'IN', new Parameter($servers));
        }

        return $query->limit(1)->fetchAll() !== [];
    }
}
