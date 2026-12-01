<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Presence;

use Cycle\Database\Injection\Fragment;
use DateTimeImmutable;

/**
 * One player's play at a glance — lifetime, first and last sighting, the server they are
 * on — in two reads, where asking {@see PresenceReader} for each fact costs seven.
 */
final class PresenceSummary
{
    /** @return array{played: int, first: ?DateTimeImmutable, last: ?DateTimeImmutable, server: ?int} */
    public function of(int $playerId): array
    {
        $totals = db()
            ->select([
                new Fragment('COALESCE(SUM(seconds), 0) AS played'),
                new Fragment('MIN(first_seen_at) AS first'),
                new Fragment('MAX(last_seen_at) AS last'),
            ])
            ->from(PresenceLedger::SERVER_TIME)
            ->where('player_id', $playerId)
            ->run()
            ->fetch();
        $open = db()
            ->select('server_id', 'started_at', 'last_seen_at')
            ->from(PresenceLedger::SESSIONS)
            ->where('ended_at', null)
            ->where('player_id', $playerId)
            ->orderBy('started_at', 'DESC')
            ->fetchAll();

        $now = time();
        $played = (int) ( $totals['played'] ?? 0 );
        $last = isset($totals['last']) ? PresenceLedger::ts($totals['last']) : null;
        foreach ($open as $session) {
            $played += max(0, $now - PresenceLedger::ts($session['started_at']));
            $last = max($last ?? 0, PresenceLedger::ts($session['last_seen_at']));
        }
        $at = static fn(?int $ts): ?DateTimeImmutable => $ts === null
            ? null
            : PresenceLedger::at($ts)->setTimezone(PresenceLedger::siteZone());

        return [
            'played' => $played,
            'first' => $at(isset($totals['first']) ? PresenceLedger::ts($totals['first']) : null),
            'last' => $at($last),
            'server' => isset($open[0]) ? (int) $open[0]['server_id'] : null,
        ];
    }
}
