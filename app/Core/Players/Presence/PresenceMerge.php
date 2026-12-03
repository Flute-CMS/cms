<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Presence;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Flute\Core\Support\RequestMemo;

/**
 * Play time of two merged players: sessions are repointed, totals are added up
 * by key. The returned snapshot is all {@see unmerge()} needs to take the
 * loser's share back out. Runs inside the merge transaction.
 */
final class PresenceMerge
{
    private const TOTALS = [
        PresenceLedger::SERVER_TIME => ['server_id'],
        PresenceLedger::DAILY_TIME => ['server_id', 'day'],
    ];

    /** @return array<string, mixed> */
    public function merge(int $winnerId, int $loserId): array
    {
        RequestMemo::forget(PresenceReader::MEMO);
        $db = db();
        // As the recorder does: an open session closing during the merge must not add seconds to the loser.
        $servers = array_map('intval', array_column(
            $db
                ->select('server_id')
                ->distinct()
                ->from(PresenceLedger::SESSIONS)
                ->where('player_id', 'IN', new Parameter([$winnerId, $loserId]))
                ->where('ended_at', null)
                ->run()
                ->fetchAll(),
            'server_id',
        ));
        sort($servers);
        $ledger = app(PresenceLedger::class);
        foreach ($servers as $serverId) {
            $ledger->lockServer($serverId);
        }
        $snapshot = [
            'sessions' => array_map('intval', array_column(
                $db->select('id')->from(PresenceLedger::SESSIONS)->where('player_id', $loserId)->run()->fetchAll(),
                'id',
            )),
        ];
        $db->update(PresenceLedger::SESSIONS, ['player_id' => $winnerId], ['player_id' => $loserId])->run();

        foreach (self::TOTALS as $table => $keyColumns) {
            $snapshot[$table] = [];
            $kept = [];
            foreach ($this->rows($table, $winnerId) as $row) {
                $kept[self::key($row, $keyColumns)] = $row;
            }

            foreach ($this->rows($table, $loserId) as $row) {
                $into = $kept[self::key($row, $keyColumns)] ?? null;
                $snapshot[$table][] = ['loser' => $row, 'winner' => $into];

                if ($into === null) {
                    $db->update($table, ['player_id' => $winnerId], ['id' => $row['id']])->run();

                    continue;
                }

                $set = [
                    'seconds' => new Fragment('seconds + ?', $row['seconds']),
                    'sessions' => new Fragment('sessions + ?', $row['sessions']),
                ];
                if (isset($row['first_seen_at'])) {
                    $set['first_seen_at'] = PresenceLedger::at(min(
                        (int) $row['first_seen_at'],
                        (int) $into['first_seen_at'],
                    ));
                    $set['last_seen_at'] = PresenceLedger::at(max(
                        (int) $row['last_seen_at'],
                        (int) $into['last_seen_at'],
                    ));
                }
                $db->update($table, $set, ['id' => $into['id']])->run();
                $db->delete($table, ['id' => $row['id']])->run();
            }
        }

        $seen = $db->select('last_seen_at')->from('players')->where('id', $loserId)->run()->fetchColumn();
        if ($seen !== null && $seen !== false) {
            $at = PresenceLedger::at(PresenceLedger::ts($seen));
            $db->update(
                'players',
                ['last_seen_at' => new Fragment(
                    'CASE WHEN last_seen_at IS NULL OR last_seen_at < ? THEN ? ELSE last_seen_at END',
                    $at,
                    $at,
                )],
                ['id' => $winnerId],
            )->run();
        }

        return $snapshot;
    }

    /**
     * Whatever the winner earned after the merge stays with the winner.
     *
     * @param array<string, mixed> $snapshot
     */
    public function unmerge(int $winnerId, int $restoredId, array $snapshot): void
    {
        RequestMemo::forget(PresenceReader::MEMO);
        $db = db();
        $sessions = array_map('intval', (array) ( $snapshot['sessions'] ?? [] ));
        if ($sessions !== []) {
            $db->update(
                PresenceLedger::SESSIONS,
                ['player_id' => $restoredId],
                [
                    'id' => new Parameter($sessions),
                    'player_id' => $winnerId,
                ],
            )->run();
        }

        foreach (self::TOTALS as $table => $keyColumns) {
            foreach ((array) ( $snapshot[$table] ?? [] ) as $entry) {
                $row = (array) ( $entry['loser'] ?? [] );
                $before = $entry['winner'] ?? null;
                $key = array_intersect_key($row, array_flip($keyColumns));
                if (count($key) !== count($keyColumns)) {
                    continue;
                }

                $set = [
                    'seconds' => new Fragment('GREATEST(seconds - ?, 0)', (int) $row['seconds']),
                    'sessions' => new Fragment('GREATEST(sessions - ?, 0)', (int) $row['sessions']),
                ];
                if (is_array($before) && isset($before['first_seen_at'], $row['last_seen_at'])) {
                    $set['first_seen_at'] = PresenceLedger::at((int) $before['first_seen_at']);
                    // Only a last visit that came from the loser goes back to the winner's own.
                    $set['last_seen_at'] = new Fragment(
                        'CASE WHEN last_seen_at = ? THEN ? ELSE last_seen_at END',
                        PresenceLedger::at((int) $row['last_seen_at']),
                        PresenceLedger::at((int) $before['last_seen_at']),
                    );
                }
                $db->update($table, $set, $key + ['player_id' => $winnerId])->run();
                if (!is_array($before)) {
                    $db->delete($table, $key + ['player_id' => $winnerId, 'seconds' => 0, 'sessions' => 0])->run();
                }

                $restored = $key
                + [
                    'player_id' => $restoredId,
                    'seconds' => (int) $row['seconds'],
                    'sessions' => (int) $row['sessions'],
                ];
                if (isset($row['first_seen_at'], $row['last_seen_at'])) {
                    $restored['first_seen_at'] = PresenceLedger::at((int) $row['first_seen_at']);
                    $restored['last_seen_at'] = PresenceLedger::at((int) $row['last_seen_at']);
                }
                $db->insert($table)->values($restored)->run();
            }
        }
    }

    /**
     * Rows of a totals table as they go into the snapshot: datetimes as unix time.
     *
     * @return list<array<string, int|string>>
     */
    private function rows(string $table, int $playerId): array
    {
        $rows = [];
        foreach (db()->select()->from($table)->where('player_id', $playerId)->run()->fetchAll() as $row) {
            $out = [
                'id' => (int) $row['id'],
                'server_id' => (int) $row['server_id'],
                'seconds' => (int) $row['seconds'],
                'sessions' => (int) $row['sessions'],
            ];
            if (isset($row['day'])) {
                $out['day'] = substr((string) $row['day'], 0, 10);
            }
            if (isset($row['first_seen_at'])) {
                $out['first_seen_at'] = PresenceLedger::ts($row['first_seen_at']);
                $out['last_seen_at'] = PresenceLedger::ts($row['last_seen_at']);
            }
            $rows[] = $out;
        }

        return $rows;
    }

    /**
     * @param array<string, int|string> $row
     * @param list<string> $columns
     */
    private static function key(array $row, array $columns): string
    {
        return implode('|', array_map(static fn(string $column): string => (string) $row[$column], $columns));
    }
}
