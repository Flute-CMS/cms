<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\PlayerPresence;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Presence\PresenceLedger;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Runtime\RequestMark;

/**
 * Who is on the linked servers now, from each one's last heartbeat. Cached state only, read once per server and
 * request; one query each for players and session starts.
 */
final class OnlineRoster
{
    /** @var list<Server>|null */
    private ?array $linked = null;

    /** @var array<int, ?array<string, mixed>> */
    private array $states = [];

    private readonly RequestMark $request;

    public function __construct(
        private readonly PlayerService $players,
        private readonly PlayerPresence $presence,
    ) {
        $this->request = new RequestMark();
    }

    public function count(): int
    {
        $count = 0;
        foreach ($this->linked() as $server) {
            $count += count($this->live($server));
        }

        return $count;
    }

    /**
     * @return list<array{
     *     server: Server,
     *     live: bool,
     *     map: ?string,
     *     max: int,
     *     players: list<array{name: string, ping: ?int, since: ?int, player: ?Player}>
     * }> `live` false = the server is linked but silent; `since` = unix start of the running session
     */
    public function servers(): array
    {
        $rows = [];
        $refs = [];
        foreach ($this->linked() as $server) {
            foreach ($this->live($server) as $index => $entry) {
                $ref = $this->players->normalizeRef(
                    new IdentityRef(
                        (string) ( $entry['identity']['type'] ?? '' ),
                        (string) ( $entry['identity']['value'] ?? '' ),
                    ),
                );
                if ($ref !== null) {
                    $refs[$server->id . ':' . $index] = $ref;
                }
            }
        }

        $found = $refs === [] ? [] : $this->players->resolveMany($refs);
        $since = $refs === []
            ? []
            : $this->presence->runningSince(array_map(static fn(Server $s): int => $s->id, $this->linked()));

        foreach ($this->linked() as $server) {
            $state = $this->state($server);
            $players = [];
            foreach ($this->live($server) as $index => $entry) {
                $key = $server->id . ':' . $index;
                $ref = $refs[$key] ?? null;
                $player = $found[$key] ?? null;
                $name = trim((string) ( $entry['name'] ?? '' ));
                $players[] = [
                    'name' => $name !== '' ? $name : ( $player === null ? '' : PlayerPanel::name($player) ),
                    'ping' => is_numeric($entry['ping'] ?? null) ? (int) $entry['ping'] : null,
                    'since' => $ref === null
                        ? null
                        : $since[$server->id][PresenceLedger::key($ref->type, $ref->value)] ?? null,
                    'player' => $player,
                ];
            }

            $map = $state['metrics']['map'] ?? null;
            $rows[] = [
                'server' => $server,
                'live' => $state !== null,
                'map' => is_string($map) && $map !== '' ? $map : null,
                'max' => (int) ( $state['max_players'] ?? 0 ),
                'players' => $players,
            ];
        }

        return $rows;
    }

    /** @return list<Server> */
    private function linked(): array
    {
        // Kept by the container between a worker's requests: a server switched off or unlinked must drop out.
        if ($this->request->changed()) {
            $this->linked = null;
            $this->states = [];
        }

        return $this->linked ??= array_values(array_filter(
            [...Server::query()->where('enabled', true)->orderBy('id', 'ASC')->fetchAll()],
            static fn(Server $server): bool => $server->connect_token !== null && $server->connect_token !== '',
        ));
    }

    /**
     * One read per server: the rows and the players matched to them by position come from the same heartbeat.
     *
     * @return ?array<string, mixed>
     */
    private function state(Server $server): ?array
    {
        if (!array_key_exists($server->id, $this->states)) {
            $this->states[$server->id] = LinkLiveState::get($server->id);
        }

        return $this->states[$server->id];
    }

    /** @return list<array<string, mixed>> */
    private function live(Server $server): array
    {
        return array_values(array_filter((array) ( $this->state($server)['players'] ?? [] ), 'is_array'));
    }
}
