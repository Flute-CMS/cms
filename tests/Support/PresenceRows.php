<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

use DateTimeImmutable;

/**
 * Removes what a test server's heartbeat left behind; players that existed before this process are kept.
 */
final class PresenceRows
{
    public static function purge(int $serverId): void
    {
        $db = db();
        $playerIds = array_map('intval', array_column(
            $db
                ->select('player_id')
                ->distinct()
                ->from('player_sessions')
                ->where('server_id', $serverId)
                ->run()
                ->fetchAll(),
            'player_id',
        ));
        foreach (['player_sessions', 'player_server_time', 'player_daily_time'] as $table) {
            $db->delete($table, ['server_id' => $serverId])->run();
        }

        $since = new DateTimeImmutable('@' . ( (int) ( $_SERVER['REQUEST_TIME'] ?? time() ) - 2 ));
        foreach ($playerIds as $playerId) {
            $created = $db->delete('players', ['id' => $playerId, 'created_at' => ['>=' => $since]])->run();
            if ($created > 0) {
                $db->delete('player_identities', ['player_id' => $playerId])->run();
            }
        }

        cache()->delete('presence.touched.' . $serverId);
    }
}
