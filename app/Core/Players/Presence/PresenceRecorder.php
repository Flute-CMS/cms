<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Presence;

use Flute\Core\Database\Entities\PlayerSession;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Events\PlayerSessionEnded;
use Flute\Core\Players\Events\PlayerSessionStarted;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Throwable;

/**
 * Write side of {@see \Flute\Core\Players\PlayerPresence}. Writes of one server
 * are serialized by a lock on its `servers` row; events fire after the commit.
 */
final class PresenceRecorder
{
    /** An open session nobody confirmed for this long belongs to a server that went silent. */
    public const STALE_AFTER = 300;

    private const TOUCH_EVERY = 60;
    private const DRIFT_TOLERANCE = 120;

    /** @var list<PlayerSessionStarted|PlayerSessionEnded> */
    private array $events = [];

    public function __construct(
        private readonly PlayerService $players,
        private readonly PresenceLedger $ledger,
        private readonly PresenceReader $reader,
    ) {
    }

    /**
     * A full player list arrived; equal to `$previousOnline` it skips the database until the next minute check.
     *
     * @param list<IdentityRef> $online
     * @param list<IdentityRef>|null $previousOnline
     */
    public function reconcile(Server $server, array $online, ?array $previousOnline = null): void
    {
        $online = $this->keyed($online);

        $fresh = $this->touchedRecently($server->id);
        if ($previousOnline !== null && $fresh && array_keys($this->keyed($previousOnline)) === array_keys($online)) {
            return;
        }

        $now = time();
        $open = $this->ledger->openOn($server->id);
        if (!$this->differs($open, $online, $now)) {
            if (!$fresh) {
                if ($open !== []) {
                    $this->ledger->touch($server->id, $now);
                }
                $this->markTouched($server->id);
            }

            return;
        }

        // Player rows are found or created before the lock: it stays short, and a
        // lost creation race is retried against a fresh snapshot.
        $players = $this->playersOf(array_diff_key($online, array_column($open, null, 'key')));

        $this->locked($server->id, function () use ($server, $online, $players, $now): void {
            $staying = $leaving = [];
            foreach ($this->ledger->openOn($server->id) as $session) {
                $players[$session['key']] ??= $session['player_id'];
                $reason = match (true) {
                    $session['seen'] < ( $now - self::STALE_AFTER ) => PlayerSession::REASON_STALE,
                    !isset($online[$session['key']]),
                    ( $now - $session['started'] ) >= PresenceLedger::MAX_SESSION,
                    isset($staying[$session['key']]),
                        => PlayerSession::REASON_SYNC,
                    default => null,
                };
                if ($reason === null) {
                    $staying[$session['key']] = true;

                    continue;
                }

                $leaving[] = $session
                + [
                    'ended' => $reason === PlayerSession::REASON_STALE ? $session['seen'] : $now,
                    'reason' => $reason,
                ];
            }
            $this->end($leaving);

            $joined = array_diff_key($online, $staying);
            // Someone else closed a session between the first look and the lock.
            $players += $this->playersOf(array_diff_key($joined, $players));

            $this->ledger->touch($server->id, $now);
            $this->start($server->id, $joined, $players, $now, PlayerSession::SOURCE_SYNC);
        });

        $this->markTouched($server->id);
    }

    /**
     * Keeps the open sessions of a server alive on a heartbeat that carried no
     * full list; writes at most once a minute.
     */
    public function seen(Server $server): void
    {
        if ($this->touchedRecently($server->id)) {
            return;
        }

        $this->ledger->touch($server->id, time());
        $this->markTouched($server->id);
    }

    /** Idempotent: an already open session of this identity is returned as is. */
    public function open(Server $server, IdentityRef $identity, ?string $name = null): ?PlayerSession
    {
        $online = $this->keyed([new IdentityRef(
            $identity->type,
            $identity->value,
            $name === null ? [] : ['name' => $name],
        )]);
        if ($online === []) {
            return null;
        }

        $key = (string) array_key_first($online);
        $players = $this->playersOf($online);

        $id = $this->locked($server->id, function () use ($server, $online, $players, $key): ?int {
            foreach ($this->ledger->openOn($server->id) as $session) {
                if ($session['key'] === $key) {
                    return $session['id'];
                }
            }

            return $this->start($server->id, $online, $players, time(), PlayerSession::SOURCE_EVENT)[0] ?? null;
        });

        return $id === null ? null : $this->reader->session($id);
    }

    /**
     * No open session — nothing happens: `$reportedSeconds` is the plugin's own
     * count and only serves to log a disagreement with the site's.
     */
    public function close(Server $server, IdentityRef $identity, ?int $reportedSeconds = null): ?PlayerSession
    {
        $key = array_key_first($this->keyed([$identity]));
        if ($key === null) {
            return null;
        }

        $closed = $this->locked($server->id, function () use ($server, $key): ?array {
            foreach ($this->ledger->openOn($server->id) as $session) {
                if ($session['key'] === $key) {
                    $session += ['ended' => time(), 'reason' => PlayerSession::REASON_QUIT];

                    return [$session['id'], $this->end([$session])[$session['id']]];
                }
            }

            return null;
        });
        if ($closed === null) {
            return null;
        }

        if ($reportedSeconds !== null && abs($reportedSeconds - $closed[1]) > self::DRIFT_TOLERANCE) {
            logs()->info('gamelink.presence.drift', [
                'server' => $server->id,
                'session' => $closed[0],
                'site' => $closed[1],
                'plugin' => $reportedSeconds,
            ]);
        }

        return $this->reader->session($closed[0]);
    }

    /** Ends sessions of servers that went silent, at the moment they were last confirmed. */
    public function closeStale(): int
    {
        $cutoff = time() - self::STALE_AFTER;
        $serverIds = array_column(
            db()
                ->select('server_id')
                ->distinct()
                ->from(PresenceLedger::SESSIONS)
                ->where('ended_at', null)
                ->where('last_seen_at', '<', PresenceLedger::at($cutoff))
                ->run()
                ->fetchAll(),
            'server_id',
        );

        $closed = 0;
        foreach ($serverIds as $serverId) {
            $closed += $this->locked((int) $serverId, fn(): int => count($this->end(array_map(
                static fn(array $session): array => $session
                + [
                    'ended' => $session['seen'],
                    'reason' => PlayerSession::REASON_STALE,
                ],
                $this->ledger->openOn((int) $serverId, $cutoff),
            ))));
        }

        return $closed;
    }

    /**
     * @param array<array-key, IdentityRef> $refs
     * @return array<string, IdentityRef> by session key, normalized
     */
    private function keyed(array $refs): array
    {
        $keyed = [];
        foreach ($refs as $ref) {
            $normalized = $ref instanceof IdentityRef ? $this->players->normalizeRef($ref) : null;
            if ($normalized !== null && strlen($normalized->type) <= 32 && strlen($normalized->value) <= 64) {
                $keyed[PresenceLedger::key($normalized->type, $normalized->value)] = $normalized;
            }
        }
        ksort($keyed);

        return $keyed;
    }

    /**
     * @param list<array{key: string, started: int, seen: int}> $open
     * @param array<string, IdentityRef> $online
     */
    private function differs(array $open, array $online, int $now): bool
    {
        if (count($open) !== count($online)) {
            return true;
        }

        foreach ($open as $session) {
            if (
                !isset($online[$session['key']])
                || $session['seen'] < ( $now - self::STALE_AFTER )
                || ( $now - $session['started'] ) >= PresenceLedger::MAX_SESSION
            ) {
                return true;
            }
        }

        return count(array_unique(array_column($open, 'key'))) !== count($open);
    }

    /**
     * @param array<string, IdentityRef> $refs
     * @return array<string, int> session key => player id
     */
    private function playersOf(array $refs): array
    {
        $names = [];
        foreach ($refs as $key => $ref) {
            $names[$key] = isset($ref->meta['name']) && $ref->meta['name'] !== '' ? (string) $ref->meta['name'] : null;
        }

        $ids = [];
        foreach ($this->players->findOrCreateMany($refs, $names) as $key => $player) {
            if ($player !== null) {
                $ids[$key] = $player->id;
            }
        }

        return $ids;
    }

    /**
     * @param array<string, IdentityRef> $joined
     * @param array<string, int> $players
     * @return list<int> ids of the opened sessions
     */
    private function start(int $serverId, array $joined, array $players, int $now, string $source): array
    {
        $entries = [];
        foreach ($joined as $key => $ref) {
            if (isset($players[$key])) {
                $name = (string) ( $ref->meta['name'] ?? '' );
                $entries[] = [
                    'player_id' => $players[$key],
                    'type' => $ref->type,
                    'value' => $ref->value,
                    'name' => $name === '' ? null : mb_substr($name, 0, 64),
                ];
            }
        }

        $ids = [];
        foreach ($this->ledger->open($serverId, $entries, $now, $source) as $opened) {
            $ids[] = $opened['id'];
            $this->events[] = new PlayerSessionStarted(
                $opened['id'],
                $opened['player_id'],
                $serverId,
                PresenceLedger::at($now),
            );
        }

        return $ids;
    }

    /**
     * @param list<array{id: int, player_id: int, server_id: int, started: int, ended: int, reason: string}> $sessions
     * @return array<int, int> session id => seconds counted
     */
    private function end(array $sessions): array
    {
        $closed = $this->ledger->close($sessions);
        foreach ($sessions as $session) {
            $seconds = $closed[$session['id']];
            $this->events[] = new PlayerSessionEnded(
                $session['id'],
                $session['player_id'],
                $session['server_id'],
                $seconds,
                PresenceLedger::at($session['started']),
                PresenceLedger::at($session['started'] + $seconds),
                $session['reason'],
            );
        }

        return $closed;
    }

    /**
     * Runs `$work` in a transaction holding the server row, then fires what it queued.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function locked(int $serverId, callable $work): mixed
    {
        $database = db();
        $database->begin();

        try {
            $this->ledger->lockServer($serverId);
            $result = $work();
            $database->commit();
        } catch (Throwable $e) {
            $database->rollback();
            $this->events = [];

            throw $e;
        }

        $events = $this->events;
        $this->events = [];
        foreach ($events as $event) {
            try {
                events()->dispatch($event, $event::NAME);
            } catch (Throwable $e) {
                logs()->warning('gamelink.presence.listener_failed', [
                    'event' => $event::NAME,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $result;
    }

    private function touchedRecently(int $serverId): bool
    {
        try {
            return cache()->get('presence.touched.' . $serverId) !== null;
        } catch (Throwable) {
            return false;
        }
    }

    private function markTouched(int $serverId): void
    {
        try {
            cache()->set('presence.touched.' . $serverId, time(), self::TOUCH_EVERY);
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — without the marker every heartbeat checks the database: slower, still right
        }
    }
}
