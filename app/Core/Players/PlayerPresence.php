<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

use DateTimeImmutable;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerSession;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Presence\PresenceReader;
use Flute\Core\Players\Presence\PresenceRecorder;
use Flute\Core\Players\Values\IdentityRef;

/**
 * Who was on which server and for how long. The site counts the time itself from
 * GameLink heartbeats: a session opens when a player shows up in a full sync and
 * closes when they are gone from the next one — what the plugin reports as
 * duration is never written.
 *
 * Writes of one server are serialized by a lock on its `servers` row; events fire
 * after the commit.
 */
final class PlayerPresence
{
    public function __construct(
        private readonly PlayerService $players,
        private readonly PresenceRecorder $recorder,
        private readonly PresenceReader $reader,
    ) {
    }

    /**
     * A full player list arrived; when equal to `$previousOnline`, the database is skipped until the next minute check.
     *
     * @param list<IdentityRef> $online
     * @param list<IdentityRef>|null $previousOnline
     */
    public function reconcile(Server $server, array $online, ?array $previousOnline = null): void
    {
        $this->recorder->reconcile($server, $online, $previousOnline);
    }

    /**
     * Keeps the open sessions of a server alive on a heartbeat that carried no
     * full list; writes at most once a minute.
     */
    public function seen(Server $server): void
    {
        $this->recorder->seen($server);
    }

    /** Idempotent: an already open session of this identity is returned as is. */
    public function open(Server $server, IdentityRef $identity, ?string $name = null): ?PlayerSession
    {
        return $this->recorder->open($server, $identity, $name);
    }

    /**
     * No open session — nothing happens: `$reportedSeconds` is the plugin's own
     * count and only serves to log a disagreement with the site's.
     */
    public function close(Server $server, IdentityRef $identity, ?int $reportedSeconds = null): ?PlayerSession
    {
        return $this->recorder->close($server, $identity, $reportedSeconds);
    }

    /** Ends sessions of servers that went silent, at the moment they were last confirmed. */
    public function closeStale(): int
    {
        return $this->recorder->closeStale();
    }

    /** Lifetime seconds, the running session included; no server = all of them. */
    public function timeOn(Player $player, ?Server $server = null): int
    {
        return $this->reader->lifetime(self::ids($player), $server?->id);
    }

    /** {@see timeOn()} over every player of a site account. */
    public function timeOnForUser(User $user, ?Server $server = null): int
    {
        $ids = [];
        foreach ($this->players->playersOf($user) as $player) {
            if (isset($player->id)) {
                $ids[] = $player->id;
            }
        }

        return $this->reader->lifetime($ids, $server?->id);
    }

    /** Seconds within [$from, $to): whole site days from the daily totals, partial days from sessions. */
    public function timeBetween(
        Player $player,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $serverId = null,
    ): int {
        return $this->reader->between(self::ids($player), $from, $to, $serverId)[self::id($player)] ?? 0;
    }

    /** @return array<string, int> 'Y-m-d' (site day) => seconds; days without play are absent */
    public function daily(Player $player, DateTimeImmutable $from, DateTimeImmutable $to, ?int $serverId = null): array
    {
        return $this->reader->daily(self::id($player), $from, $to, $serverId);
    }

    /**
     * @param list<int> $playerIds
     * @return array<int, int> playerId => seconds; players without play are absent
     */
    public function timeForPlayers(
        array $playerIds,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $serverId = null,
    ): array {
        return $this->reader->between($playerIds, $from, $to, $serverId);
    }

    /** @return list<\Flute\Core\Database\Entities\PlayerServerTime> longest first, running sessions included */
    public function servers(Player $player): array
    {
        return $this->reader->servers(self::id($player));
    }

    /**
     * Counted by site day: every day [$from, $to) touches is taken whole.
     *
     * @return list<array{player_id: int, seconds: int}>
     */
    public function top(DateTimeImmutable $from, DateTimeImmutable $to, ?int $serverId = null, int $limit = 10): array
    {
        return $this->reader->top($from, $to, $serverId, max(1, min(100, $limit)));
    }

    /** @return list<PlayerSession> newest first, as far back as sessions are kept */
    public function sessions(Player $player, int $limit = 20, ?int $beforeId = null, ?int $serverId = null): array
    {
        return $this->reader->sessions(self::id($player), max(1, min(100, $limit)), $beforeId, $serverId);
    }

    public function lastSeen(Player $player, ?Server $server = null): ?DateTimeImmutable
    {
        return $this->reader->seen(self::id($player), $server?->id, false);
    }

    public function firstSeen(Player $player, ?Server $server = null): ?DateTimeImmutable
    {
        return $this->reader->seen(self::id($player), $server?->id, true);
    }

    /** Server the player is on right now, by the open session. */
    public function currentServer(Player $player): ?int
    {
        return $this->reader->currentServer(self::id($player));
    }

    /**
     * {@see currentServer()} for a whole list in one query.
     *
     * @param list<int> $playerIds
     * @return array<int, int> player id => server id; players not on a server are absent
     */
    public function currentServers(array $playerIds): array
    {
        return $this->reader->currentServers($playerIds);
    }

    /**
     * When each player now on the given servers joined, for a whole roster in one query.
     *
     * @param list<int> $serverIds
     * @return array<int, array<string, int>> server id => "type:value" (lower-cased value) => unix start
     */
    public function runningSince(array $serverIds): array
    {
        return $this->reader->runningSince($serverIds);
    }

    /** An account without a stored player has a transient one: no id, no time. */
    private static function id(Player $player): int
    {
        return isset($player->id) ? $player->id : 0;
    }

    /** @return list<int> */
    private static function ids(Player $player): array
    {
        return isset($player->id) ? [$player->id] : [];
    }
}
