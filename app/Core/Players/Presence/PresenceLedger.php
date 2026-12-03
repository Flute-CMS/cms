<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Presence;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use DateTimeZone;
use Flute\Core\Support\RequestMemo;

/**
 * Rows behind {@see \Flute\Core\Players\PlayerPresence}: session rows and the two
 * totals they feed. Every write here expects the caller to hold the server row lock.
 */
final class PresenceLedger
{
    public const SESSIONS = 'player_sessions';
    public const SERVER_TIME = 'player_server_time';
    public const DAILY_TIME = 'player_daily_time';

    /** A session never grows past a week: a failed sweep must not mint an endless one. */
    public const MAX_SESSION = 604800;

    public static function siteZone(): DateTimeZone
    {
        return new DateTimeZone((string) config('app.timezone', date_default_timezone_get()));
    }

    public static function at(int $timestamp): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . $timestamp);
    }

    /** Unix time of a datetime column read through the query builder. */
    public static function ts(mixed $value): int
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->getTimestamp();
        }

        return ( new DateTimeImmutable((string) $value, db()->getDriver()->getTimezone()) )->getTimestamp();
    }

    public static function key(string $type, string $value): string
    {
        return $type . ':' . mb_strtolower($value);
    }

    /**
     * Seconds of [$from, $to) by calendar day of the site.
     *
     * @return array<string, int> 'Y-m-d' => seconds
     */
    public static function slices(int $from, int $to, ?DateTimeZone $zone = null): array
    {
        $zone ??= self::siteZone();
        $slices = [];
        while ($from < $to) {
            $day = self::at($from)->setTimezone($zone);
            $end = min($to, $day->modify('tomorrow')->getTimestamp());
            $slices[$day->format('Y-m-d')] = $end - $from;
            $from = $end;
        }

        return $slices;
    }

    public function lockServer(int $serverId): void
    {
        db()->select('id')->from('servers')->where('id', $serverId)->forUpdate()->run()->fetch();
    }

    /**
     * @return list<array{id: int, player_id: int, server_id: int, key: string, started: int, seen: int}>
     */
    public function openOn(int $serverId, ?int $seenBefore = null): array
    {
        $select = db()
            ->select('id', 'player_id', 'server_id', 'identity_type', 'identity_value', 'started_at', 'last_seen_at')
            ->from(self::SESSIONS)
            ->where('server_id', $serverId)
            ->where('ended_at', null);
        if ($seenBefore !== null) {
            $select->where('last_seen_at', '<', self::at($seenBefore));
        }

        return array_values(array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'player_id' => (int) $row['player_id'],
            'server_id' => (int) $row['server_id'],
            'key' => self::key((string) $row['identity_type'], (string) $row['identity_value']),
            'started' => self::ts($row['started_at']),
            'seen' => self::ts($row['last_seen_at']),
        ], $select->run()->fetchAll()));
    }

    public function touch(int $serverId, int $now): void
    {
        RequestMemo::forget(PresenceReader::MEMO);
        db()->update(
            self::SESSIONS,
            ['last_seen_at' => self::at($now)],
            ['server_id' => $serverId, 'ended_at' => null],
        )->run();
    }

    /**
     * @param list<array{player_id: int, type: string, value: string, name: ?string}> $entries
     * @return list<array{id: int, player_id: int}>
     */
    public function open(int $serverId, array $entries, int $now, string $source): array
    {
        RequestMemo::forget(PresenceReader::MEMO);
        if ($entries === []) {
            return [];
        }

        $at = self::at($now);
        db()
            ->insert(self::SESSIONS)
            ->values(array_map(static fn(array $entry): array => [
                'player_id' => $entry['player_id'],
                'server_id' => $serverId,
                'identity_type' => $entry['type'],
                'identity_value' => $entry['value'],
                'name' => $entry['name'],
                'started_at' => $at,
                'last_seen_at' => $at,
                'seconds' => 0,
                'source' => $source,
            ], $entries))
            ->run();

        $ids = [];
        foreach (db()
            ->select('id', 'identity_type', 'identity_value')
            ->from(self::SESSIONS)
            ->where(['server_id' => $serverId, 'ended_at' => null, 'started_at' => $at])
            ->run()
            ->fetchAll() as $row) {
            $ids[self::key((string) $row['identity_type'], (string) $row['identity_value'])] = (int) $row['id'];
        }

        $opened = [];
        foreach ($entries as $entry) {
            $opened[] = ['id' => $ids[self::key($entry['type'], $entry['value'])], 'player_id' => $entry['player_id']];
        }

        $counts = array_count_values(array_column($entries, 'player_id'));
        $day = $at->setTimezone(self::siteZone())->format('Y-m-d');

        $this->countSessions(
            self::SERVER_TIME,
            ['server_id' => $serverId],
            $counts,
            [
                'last_seen_at' => $at,
            ],
            ['first_seen_at' => $at],
        );
        $this->countSessions(self::DAILY_TIME, ['server_id' => $serverId, 'day' => $day], $counts);

        db()->update('players', ['last_seen_at' => $at], ['id' => new Parameter(array_keys($counts))])->run();

        return $opened;
    }

    /**
     * Ends open sessions of one server, each at its `ended`, and adds their seconds
     * to both totals.
     *
     * @param list<array{id: int, player_id: int, server_id: int, started: int, ended: int}> $sessions
     * @return array<int, int> session id => seconds counted
     */
    public function close(array $sessions): array
    {
        RequestMemo::forget(PresenceReader::MEMO);
        if ($sessions === []) {
            return [];
        }

        $serverId = $sessions[0]['server_id'];
        $seconds = $ends = $time = $last = $fresh = $daily = [];
        foreach ($sessions as $session) {
            $counted = max(0, min(self::MAX_SESSION, $session['ended'] - $session['started']));
            $ended = $session['started'] + $counted;
            $seconds[$session['id']] = $counted;
            $ends[$session['id']] = self::at($ended);

            $playerId = $session['player_id'];
            $time[$playerId] = ( $time[$playerId] ?? 0 ) + $counted;
            $last[$playerId] = max($last[$playerId] ?? 0, $ended);
            $fresh[$playerId] ??= ['sessions' => 1, 'first_seen_at' => self::at($session['started'])];
            foreach (self::slices($session['started'], $ended) as $day => $part) {
                $daily[$day][$playerId] = ( $daily[$day][$playerId] ?? 0 ) + $part;
            }
        }
        $last = array_map(self::at(...), $last);

        $closed = db()->update(
            self::SESSIONS,
            [
                'ended_at' => self::pick('id', $ends),
                'last_seen_at' => self::pick('id', $ends),
                'seconds' => self::pick('id', $seconds),
            ],
            ['id' => new Parameter(array_keys($seconds)), 'ended_at' => null],
        )->run();
        if ($closed !== count($seconds)) {
            // Rolls the batch back: the totals below would count a session twice.
            throw new \RuntimeException('Presence: a session was closed outside the server lock.');
        }

        foreach ($fresh as $playerId => $columns) {
            $fresh[$playerId] = $columns + ['last_seen_at' => $last[$playerId]];
        }
        $this->add(
            self::SERVER_TIME,
            ['server_id' => $serverId],
            $time,
            ['last_seen_at' => self::pick('player_id', $last, 'GREATEST(last_seen_at, ', ')')],
            $fresh,
        );
        foreach ($daily as $day => $parts) {
            $this->add(self::DAILY_TIME, ['server_id' => $serverId, 'day' => $day], $parts, [], []);
        }

        db()->update(
            'players',
            ['last_seen_at' => self::pick(
                'id',
                $last,
                "GREATEST(COALESCE(last_seen_at, '1970-01-02 00:00:00'), ",
                ')',
            )],
            ['id' => new Parameter(array_keys($last))],
        )->run();

        return $seconds;
    }

    /**
     * One more started session per player on a totals row, creating missing rows.
     *
     * @param array<string, mixed> $key
     * @param array<int, int> $counts playerId => sessions opened
     * @param array<string, mixed> $set
     * @param array<string, mixed> $fresh extra columns of a new row
     */
    private function countSessions(string $table, array $key, array $counts, array $set = [], array $fresh = []): void
    {
        RequestMemo::forget(PresenceReader::MEMO);
        $known = $this->known($table, $key, array_keys($counts));

        $byCount = [];
        foreach ($known as $playerId) {
            $byCount[$counts[$playerId]][] = $playerId;
        }
        foreach ($byCount as $count => $playerIds) {
            db()->update(
                $table,
                ['sessions' => new Fragment('sessions + ?', $count)] + $set,
                $key + ['player_id' => new Parameter($playerIds)],
            )->run();
        }

        $rows = [];
        foreach (array_diff_key($counts, array_flip($known)) as $playerId => $count) {
            $rows[] = $key + ['player_id' => $playerId, 'seconds' => 0, 'sessions' => $count] + $set + $fresh;
        }
        if ($rows !== []) {
            db()->insert($table)->values($rows)->run();
        }
    }

    /**
     * Seconds per player onto a totals row, creating missing rows.
     *
     * @param array<string, mixed> $key
     * @param array<int, int> $seconds playerId => seconds to add
     * @param array<string, mixed> $set
     * @param array<int, array<string, mixed>> $fresh playerId => extra columns of a new row
     */
    private function add(string $table, array $key, array $seconds, array $set, array $fresh): void
    {
        RequestMemo::forget(PresenceReader::MEMO);
        $known = $this->known($table, $key, array_keys($seconds));

        db()->update(
            $table,
            ['seconds' => self::pick('player_id', $seconds, 'seconds + ')] + $set,
            $key + ['player_id' => new Parameter(array_keys($seconds))],
        )->run();

        $rows = [];
        foreach (array_diff_key($seconds, array_flip($known)) as $playerId => $counted) {
            $rows[] =
                $key + ['player_id' => $playerId, 'seconds' => $counted] + ( $fresh[$playerId] ?? ['sessions' => 0] );
        }
        if ($rows !== []) {
            db()->insert($table)->values($rows)->run();
        }
    }

    /**
     * @param array<string, mixed> $key
     * @param list<int> $playerIds
     * @return list<int> players that have a row
     */
    private function known(string $table, array $key, array $playerIds): array
    {
        return array_map('intval', array_column(
            db()
                ->select('player_id')
                ->from($table)
                ->where($key)
                ->where('player_id', 'IN', new Parameter($playerIds))
                ->run()
                ->fetchAll(),
            'player_id',
        ));
    }

    /**
     * SQL for the value `$map` holds for the row's `$column`.
     *
     * @param array<int, mixed> $map
     */
    private static function pick(string $column, array $map, string $before = '', string $after = ''): Fragment
    {
        $parameters = [];
        foreach ($map as $id => $value) {
            array_push($parameters, $id, $value);
        }

        return new Fragment(
            $before . 'CASE ' . $column . str_repeat(' WHEN ? THEN ?', count($map)) . ' END' . $after,
            ...$parameters,
        );
    }
}
