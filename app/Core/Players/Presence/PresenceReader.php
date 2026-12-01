<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Presence;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Cycle\Database\Query\SelectQuery;
use DateTimeImmutable;
use Flute\Core\Database\Entities\PlayerServerTime;
use Flute\Core\Database\Entities\PlayerSession;
use Flute\Core\Support\RequestMemo;

/**
 * Read side of {@see \Flute\Core\Players\PlayerPresence}. Totals hold closed
 * sessions only, so every answer adds the running part of the open ones.
 */
final class PresenceReader
{
    /** Reads of this request; {@see PresenceLedger} forgets them on every write. */
    public const MEMO = 'players.presence';

    /** @param list<int> $playerIds */
    public function lifetime(array $playerIds, ?int $serverId): int
    {
        if ($playerIds === []) {
            return 0;
        }

        $closed = (int) RequestMemo::remember(
            self::MEMO,
            'closed|' . implode(',', $playerIds) . '|' . $serverId,
            fn(): mixed => $this
                ->scoped(
                    db()->select([new Fragment('COALESCE(SUM(seconds), 0) AS total')]),
                    PresenceLedger::SERVER_TIME,
                    $serverId,
                )
                ->where('player_id', 'IN', new Parameter($playerIds))
                ->run()
                ->fetchColumn(),
        );

        $now = time();

        return $closed
        + array_sum(array_map(
            static fn(array $s): int => max(0, $now - $s['started']),
            $this->open($playerIds, $serverId),
        ));
    }

    /**
     * @param list<int> $playerIds
     * @return array<int, int>
     */
    public function between(array $playerIds, DateTimeImmutable $from, DateTimeImmutable $to, ?int $serverId): array
    {
        $a = $from->getTimestamp();
        $b = $to->getTimestamp();
        $playerIds = array_values(array_unique(array_filter(array_map('intval', $playerIds))));
        if ($playerIds === [] || $b <= $a) {
            return [];
        }

        $zone = PresenceLedger::siteZone();
        $midnight = PresenceLedger::at($a)->setTimezone($zone)->setTime(0, 0);
        $firstDay = $midnight->getTimestamp() === $a ? $midnight : $midnight->modify('+1 day');
        $lastDay = PresenceLedger::at($b)->setTimezone($zone)->setTime(0, 0);

        $totals = [];
        $edges = [[$a, $b]];
        if ($firstDay < $lastDay) {
            $edges = [[$a, $firstDay->getTimestamp()], [$lastDay->getTimestamp(), $b]];
            $rows = $this
                ->scoped(
                    db()->select(['player_id', new Fragment('SUM(seconds) AS total')]),
                    PresenceLedger::DAILY_TIME,
                    $serverId,
                )
                ->where('player_id', 'IN', new Parameter($playerIds))
                ->where('day', '>=', $firstDay->format('Y-m-d'))
                ->where('day', '<', $lastDay->format('Y-m-d'))
                ->groupBy('player_id')
                ->run()
                ->fetchAll();
            foreach ($rows as $row) {
                $totals[(int) $row['player_id']] = (int) $row['total'];
            }
        }

        foreach ($edges as [$x, $y]) {
            if ($x >= $y) {
                continue;
            }

            $rows = $this
                ->scoped(db()->select('player_id', 'started_at', 'seconds'), PresenceLedger::SESSIONS, $serverId)
                ->where('player_id', 'IN', new Parameter($playerIds))
                ->where('started_at', '<', PresenceLedger::at($y))
                ->where('ended_at', '>', PresenceLedger::at($x))
                ->run()
                ->fetchAll();
            foreach ($rows as $row) {
                $started = PresenceLedger::ts($row['started_at']);
                $playerId = (int) $row['player_id'];
                $totals[$playerId] =
                    ( $totals[$playerId] ?? 0 ) + self::overlap($started, $started + (int) $row['seconds'], $x, $y);
            }
        }

        $now = time();
        foreach ($this->open($playerIds, $serverId) as $session) {
            $totals[$session['player_id']] =
                ( $totals[$session['player_id']] ?? 0 ) + self::overlap($session['started'], $now, $a, $b);
        }

        return array_filter($totals);
    }

    /** @return array<string, int> */
    public function daily(int $playerId, DateTimeImmutable $from, DateTimeImmutable $to, ?int $serverId): array
    {
        $window = self::days($from, $to);
        if ($window === null || $playerId === 0) {
            return [];
        }

        $days = [];
        $rows = RequestMemo::remember(
            self::MEMO,
            'daily|' . $playerId . '|' . $window['first'] . '|' . $window['end'] . '|' . $serverId,
            fn(): array => $this
                ->scoped(
                    db()->select(['day', new Fragment('SUM(seconds) AS total')]),
                    PresenceLedger::DAILY_TIME,
                    $serverId,
                )
                ->where('player_id', $playerId)
                ->where('day', '>=', $window['first'])
                ->where('day', '<', $window['end'])
                ->groupBy('day')
                ->run()
                ->fetchAll(),
        );
        foreach ($rows as $row) {
            $days[substr((string) $row['day'], 0, 10)] = (int) $row['total'];
        }

        $now = time();
        foreach ($this->open([$playerId], $serverId) as $session) {
            $slices = PresenceLedger::slices(max($session['started'], $window['from']), min($now, $window['to']));
            foreach ($slices as $day => $seconds) {
                $days[$day] = ( $days[$day] ?? 0 ) + $seconds;
            }
        }

        $days = array_filter($days);
        ksort($days);

        return $days;
    }

    /** @return list<array{player_id: int, seconds: int}> */
    public function top(DateTimeImmutable $from, DateTimeImmutable $to, ?int $serverId, int $limit): array
    {
        $window = self::days($from, $to);
        if ($window === null) {
            return [];
        }

        $sum = fn(): SelectQuery => $this
            ->scoped(
                db()->select(['player_id', new Fragment('SUM(seconds) AS total')]),
                PresenceLedger::DAILY_TIME,
                $serverId,
            )
            ->where('day', '>=', $window['first'])
            ->where('day', '<', $window['end'])
            ->groupBy('player_id');

        $totals = [];
        foreach ($sum()->orderBy(new Fragment('SUM(seconds)'), 'DESC')->limit($limit)->run()->fetchAll() as $row) {
            $totals[(int) $row['player_id']] = (int) $row['total'];
        }

        // A running session can lift a player past the stored top: add those players
        // with their own stored total before cutting.
        $now = time();
        $running = [];
        foreach ($this->open(null, $serverId) as $session) {
            $running[$session['player_id']] =
                ( $running[$session['player_id']] ?? 0 )
                + self::overlap($session['started'], $now, $window['from'], $window['to']);
        }

        $missing = array_keys(array_diff_key($running, $totals));
        if ($missing !== []) {
            foreach ($sum()->where('player_id', 'IN', new Parameter($missing))->run()->fetchAll() as $row) {
                $totals[(int) $row['player_id']] = (int) $row['total'];
            }
        }
        foreach ($running as $playerId => $seconds) {
            $totals[$playerId] = ( $totals[$playerId] ?? 0 ) + $seconds;
        }

        $totals = array_filter($totals);
        arsort($totals);

        $top = [];
        foreach (array_slice($totals, 0, $limit, true) as $playerId => $seconds) {
            $top[] = ['player_id' => $playerId, 'seconds' => $seconds];
        }

        return $top;
    }

    /** @return list<PlayerServerTime> */
    public function servers(int $playerId): array
    {
        if ($playerId === 0) {
            return [];
        }

        $ids = db()->select('id')->from(PresenceLedger::SERVER_TIME)->where('player_id', $playerId)->run()->fetchAll();

        $rows = [];
        foreach ($this->entities(PlayerServerTime::class, array_column($ids, 'id')) as $row) {
            // A copy: the running part below must not stick to the entity the ORM keeps.
            $rows[$row->server_id] = clone $row;
        }

        $now = time();
        foreach ($this->open([$playerId], null) as $session) {
            if (isset($rows[$session['server_id']])) {
                $rows[$session['server_id']]->seconds += max(0, $now - $session['started']);
            }
        }

        usort($rows, static fn(PlayerServerTime $a, PlayerServerTime $b): int => $b->seconds <=> $a->seconds);

        return $rows;
    }

    /** @return list<PlayerSession> */
    public function sessions(int $playerId, int $limit, ?int $beforeId, ?int $serverId): array
    {
        $select = $this->scoped(db()->select('id'), PresenceLedger::SESSIONS, $serverId)->where('player_id', $playerId);
        if ($beforeId !== null) {
            $select->where('id', '<', $beforeId);
        }

        return $this->entities(PlayerSession::class, array_column(
            $select->orderBy('id', 'DESC')->limit($limit)->run()->fetchAll(),
            'id',
        ));
    }

    public function session(int $id): ?PlayerSession
    {
        return $this->entities(PlayerSession::class, [$id])[0] ?? null;
    }

    /**
     * Entities by id, in the order given. These rows are written past the ORM, so a
     * copy it already holds is dropped first — it would come back with old columns.
     *
     * @template T of PlayerSession|PlayerServerTime
     * @param class-string<T> $class
     * @param array<mixed> $ids
     * @return list<T>
     */
    private function entities(string $class, array $ids): array
    {
        $ids = array_map('intval', $ids);
        if ($ids === []) {
            return [];
        }

        $orm = orm();
        $heap = $orm->getHeap();
        $role = $orm->resolveRole($class);
        foreach ($ids as $id) {
            $held = $heap->find($role, ['id' => $id]);
            if ($held !== null) {
                $heap->detach($held);
            }
        }

        $found = [];
        foreach ($class::query()->where('id', 'IN', new Parameter($ids))->fetchAll() as $entity) {
            $found[$entity->id] = $entity;
        }

        $ordered = [];
        foreach ($ids as $id) {
            if (isset($found[$id])) {
                $ordered[] = $found[$id];
            }
        }

        return $ordered;
    }

    public function seen(int $playerId, ?int $serverId, bool $first): ?DateTimeImmutable
    {
        if ($playerId === 0) {
            return null;
        }

        $column = $first ? 'MIN(first_seen_at)' : 'MAX(last_seen_at)';
        $value = $this
            ->scoped(db()->select([new Fragment($column . ' AS at')]), PresenceLedger::SERVER_TIME, $serverId)
            ->where('player_id', $playerId)
            ->run()
            ->fetchColumn();
        $at = $value === null || $value === false ? null : PresenceLedger::ts($value);

        if (!$first) {
            foreach ($this->open([$playerId], $serverId) as $session) {
                $at = max($at ?? 0, $session['seen']);
            }
        }

        return $at === null ? null : PresenceLedger::at($at)->setTimezone(PresenceLedger::siteZone());
    }

    public function currentServer(int $playerId): ?int
    {
        return $this->currentServers([$playerId])[$playerId] ?? null;
    }

    /**
     * @param list<int> $playerIds
     * @return array<int, int> player id => server of the latest open session; players not on a server are absent
     */
    public function currentServers(array $playerIds): array
    {
        $open = $this->open(array_values(array_unique($playerIds)), null);
        usort($open, static fn(array $a, array $b): int => $a['started'] <=> $b['started']);

        $current = [];
        foreach ($open as $session) {
            $current[$session['player_id']] = $session['server_id'];
        }

        return $current;
    }

    /**
     * Start of every running session of the given servers.
     *
     * @param list<int> $serverIds
     * @return array<int, array<string, int>> server id => {@see PresenceLedger::key()} => unix start
     */
    public function runningSince(array $serverIds): array
    {
        if ($serverIds === []) {
            return [];
        }

        $rows = db()
            ->select('server_id', 'identity_type', 'identity_value', 'started_at')
            ->from(PresenceLedger::SESSIONS)
            ->where('ended_at', null)
            ->where('server_id', 'IN', new Parameter($serverIds))
            ->run()
            ->fetchAll();

        $since = [];
        foreach ($rows as $row) {
            $key = PresenceLedger::key((string) $row['identity_type'], (string) $row['identity_value']);
            $since[(int) $row['server_id']][$key] = PresenceLedger::ts($row['started_at']);
        }

        return $since;
    }

    /**
     * @param list<int>|null $playerIds null = everyone
     * @return list<array{player_id: int, server_id: int, started: int, seen: int}>
     */
    private function open(?array $playerIds, ?int $serverId): array
    {
        if ($playerIds === []) {
            return [];
        }

        // A card line, a badge and a quest board ask about the same players' open sessions.
        return RequestMemo::remember(
            self::MEMO,
            'open|' . ( $playerIds === null ? '*' : implode(',', $playerIds) ) . '|' . $serverId,
            fn(): array => $this->openFresh($playerIds, $serverId),
        );
    }

    /**
     * @param list<int>|null $playerIds
     * @return list<array{player_id: int, server_id: int, started: int, seen: int}>
     */
    private function openFresh(?array $playerIds, ?int $serverId): array
    {
        $select = $this->scoped(
            db()->select('player_id', 'server_id', 'started_at', 'last_seen_at'),
            PresenceLedger::SESSIONS,
            $serverId,
        )->where('ended_at', null);
        if ($playerIds !== null) {
            $select->where('player_id', 'IN', new Parameter($playerIds));
        }

        return array_values(array_map(static fn(array $row): array => [
            'player_id' => (int) $row['player_id'],
            'server_id' => (int) $row['server_id'],
            'started' => PresenceLedger::ts($row['started_at']),
            'seen' => PresenceLedger::ts($row['last_seen_at']),
        ], $select->run()->fetchAll()));
    }

    private function scoped(SelectQuery $select, string $table, ?int $serverId): SelectQuery
    {
        $select->from($table);

        return $serverId === null ? $select : $select->where('server_id', $serverId);
    }

    private static function overlap(int $start, int $end, int $from, int $to): int
    {
        return max(0, min($end, $to) - max($start, $from));
    }

    /**
     * @return array{from: int, to: int, first: string, end: string}|null
     */
    private static function days(DateTimeImmutable $from, DateTimeImmutable $to): ?array
    {
        if ($to <= $from) {
            return null;
        }

        $zone = PresenceLedger::siteZone();
        $first = $from->setTimezone($zone)->setTime(0, 0);
        $end = $to->setTimezone($zone)->setTime(0, 0);
        if ($end->getTimestamp() !== $to->getTimestamp()) {
            $end = $end->modify('+1 day');
        }

        return [
            'from' => $first->getTimestamp(),
            'to' => $end->getTimestamp(),
            'first' => $first->format('Y-m-d'),
            'end' => $end->format('Y-m-d'),
        ];
    }
}
