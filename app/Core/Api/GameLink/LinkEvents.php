<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink;

use DateTimeImmutable;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\Events\GameLinkEventReceived;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Events\MatchRoundEnded;
use Flute\Core\Players\Events\PlayerKilled;
use Flute\Core\Players\Events\PlayerSanctionReported;
use Flute\Core\Players\PlayerPresence;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Resilience\Locks;
use Throwable;

/**
 * Intake of plugin events, from `POST /link/events` and `sync.events`: check, normalize, drop duplicates by id (24 h).
 * Players bind in one batch; announce in the plugin's order: raw GameLinkEventReceived, then its typed twin.
 */
final class LinkEvents
{
    public const MAX_BATCH = 100;

    public const JOIN = 'player.join';

    private const DEDUPE_TTL = 86400;
    private const MAX_DATA_BYTES = 16384;

    /** A join or quit older than this says nothing about who is on the server now. */
    private const PRESENCE_FRESH = 120;

    /** More of them in one batch is a map change or a restart: the next roster settles it in one pass. */
    private const PRESENCE_BURST = 10;

    public function __construct(
        private readonly LinkIdentity $identities,
        private readonly EventNormalizer $normalizer,
        private readonly PlayerService $players,
    ) {
    }

    /**
     * A batch over the limit is refused whole: cutting it would lose events silently.
     *
     * @param array<mixed> $events
     */
    public static function assertBatch(array $events): void
    {
        if (count($events) > self::MAX_BATCH) {
            throw ApiException::badRequest(
                'At most ' . self::MAX_BATCH . ' events per request, got ' . count($events) . '; split the batch.',
            );
        }
    }

    /**
     * @param array<mixed> $events
     * @param bool $presence false when the caller reconciles the roster itself in this request
     * @return array{accepted: int, duplicates: int, rejected: list<array{index: int, reason: string}>}
     */
    public function receive(Server $server, array $events, bool $presence = true): array
    {
        self::assertBatch($events);

        $result = ['accepted' => 0, 'duplicates' => 0, 'rejected' => []];
        $taken = [];
        foreach (array_values($events) as $index => $raw) {
            $event = $this->parse($server, $raw);
            if (is_string($event)) {
                $result['rejected'][] = ['index' => $index, 'reason' => $event];
            } elseif ($event['id'] !== null && !$this->firstSight($server->id, $event['id'])) {
                $result['duplicates']++;
            } else {
                $taken[] = $event;
            }
        }

        if ($presence) {
            $this->presence($server, $taken);
        }

        $players = $this->playerIds($taken);
        foreach ($taken as $i => $event) {
            $this->announce($server, $event, $players, $i);
            $result['accepted']++;
        }

        return $result;
    }

    /** @return array{type: string, id: ?string, at: DateTimeImmutable, identity: ?IdentityRef, name: ?string, data: array<array-key, mixed>}|string the event, or why it is refused */
    private function parse(Server $server, mixed $raw): array|string
    {
        if (!is_array($raw)) {
            return 'malformed';
        }

        $type = is_string($raw['type'] ?? null) ? trim($raw['type']) : '';
        if ($type === '' || strlen($type) > 64) {
            return 'invalid_type';
        }

        $id = $raw['id'] ?? null;
        if ($id !== null && ( !is_string($id) && !is_int($id) || (string) $id === '' || strlen((string) $id) > 64 )) {
            return 'invalid_id';
        }

        $data = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        if ($data !== [] && strlen((string) json_encode($data, JSON_PARTIAL_OUTPUT_ON_ERROR)) > self::MAX_DATA_BYTES) {
            return 'data_too_large';
        }

        $identity = $this->identities->tryParseFor($server, $raw['identity'] ?? null);
        $normalized = $this->normalizer->normalize($server, $type, $data, $identity);

        return [
            'type' => $normalized['type'],
            'id' => $id !== null ? (string) $id : null,
            'at' => self::time($raw['at'] ?? null),
            'identity' => $identity,
            'name' => is_scalar($raw['name'] ?? null) ? mb_substr((string) $raw['name'], 0, 64) : null,
            'data' => $normalized['data'],
        ];
    }

    /**
     * `player.join` / `player.quit` only speed up the play session; the sync roster stays the truth and corrects lost events.
     *
     * @param list<array<string, mixed>> $events
     */
    private function presence(Server $server, array $events): void
    {
        $now = time();
        $moves = array_filter(
            $events,
            static fn(array $e): bool => (
                in_array($e['type'], [self::JOIN, EventNormalizer::QUIT], true)
                && $e['identity'] !== null
                && abs($now - $e['at']->getTimestamp()) <= self::PRESENCE_FRESH
            ),
        );
        if (count($moves) > self::PRESENCE_BURST) {
            return;
        }

        foreach ($moves as $event) {
            try {
                $presence = app(PlayerPresence::class);
                $event['type'] === self::JOIN
                    ? $presence->open($server, $event['identity'], $event['name'])
                    : $presence->close($server, $event['identity'], $event['data']['seconds'] ?? null);
            } catch (Throwable $e) {
                logs()->warning('gamelink.presence.failed', ['server' => $server->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /** A cache that is down lets the event through: a repeat is cheaper than a loss. */
    private function firstSight(int $serverId, string $eventId): bool
    {
        $key = CacheKeys::linkEvent($serverId, $eventId);

        $first = Locks::once($key, self::DEDUPE_TTL);
        if ($first !== null) {
            return $first;
        }

        try {
            // ponytail: without a Redis cache has()+set() is not atomic — two requests carrying the
            // same id in the same instant both pass; listeners stay idempotent by `id`.
            if (cache()->has($key)) {
                return false;
            }

            cache()->set($key, 1, self::DEDUPE_TTL);
        } catch (Throwable $e) {
            logs()->warning('gamelink.event.dedupe_failed', ['server' => $serverId, 'error' => $e->getMessage()]);
        }

        return true;
    }

    /**
     * Every identity of the batch in one lookup. Events never create a player: the
     * roster of a sync does.
     *
     * @param list<array<string, mixed>> $events
     * @return array<string, ?int> by "<event index>.<role>"
     */
    private function playerIds(array $events): array
    {
        $refs = [];
        foreach ($events as $i => $event) {
            $refs[$i . '.player'] = $event['identity'];
            if ($event['type'] === EventNormalizer::DEATH) {
                $refs[$i . '.attacker'] = self::ref($event['data']['attacker'] ?? null);
                $refs[$i . '.assister'] = self::ref($event['data']['assister'] ?? null);
            } elseif (in_array($event['type'], EventNormalizer::SANCTIONS, true)) {
                $refs[$i . '.admin'] = self::ref($event['data']['admin'] ?? null);
            }
        }

        $refs = array_filter($refs);
        if ($refs === []) {
            return [];
        }

        try {
            return array_map(static fn(mixed $player): ?int => isset($player->id)
                ? (int) $player->id
                : null, $this->players->resolveMany($refs));
        } catch (Throwable $e) {
            logs()->warning('gamelink.event.players_failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * @param array<string, mixed> $event
     * @param array<string, ?int> $players
     */
    private function announce(Server $server, array $event, array $players, int $i): void
    {
        try {
            $typed = $this->typed($server, $event, $players, $i);
        } catch (Throwable $e) {
            // A malformed field drops the typed event of this one record, never the rest of the batch.
            logs()->warning('gamelink.event.malformed', ['type' => $event['type'], 'error' => $e->getMessage()]);
            $typed = null;
        }

        try {
            events()->dispatch(
                new GameLinkEventReceived(
                    $server,
                    $event['type'],
                    $event['at'],
                    $event['identity'],
                    $event['name'],
                    $event['data'],
                    $event['id'],
                    $players[$i . '.player'] ?? null,
                ),
                GameLinkEventReceived::NAME,
            );
            if ($typed !== null) {
                events()->dispatch($typed[1], $typed[0]);
            }
        } catch (Throwable $e) {
            // The event is taken; a listener must not make the plugin send it again.
            logs()->warning('gamelink.event.listener_failed', ['type' => $event['type'], 'error' => $e->getMessage()]);
        }
    }

    /**
     * @param array<string, mixed> $event
     * @param array<string, ?int> $players
     * @return ?array{0: string, 1: object}
     */
    private function typed(Server $server, array $event, array $players, int $i): ?array
    {
        return match (true) {
            $event['type'] === EventNormalizer::DEATH && $event['identity'] !== null => [
                PlayerKilled::NAME,
                new PlayerKilled(
                    $server->id,
                    $event['identity'],
                    self::ref($event['data']['attacker'] ?? null),
                    self::ref($event['data']['assister'] ?? null),
                    (string) $event['data']['weapon'],
                    (bool) $event['data']['headshot'],
                    $event['data']['match_id'] ?? null,
                    $event['data']['round'] ?? null,
                    $event['at'],
                    $players[$i . '.player'] ?? null,
                    $players[$i . '.attacker'] ?? null,
                    $players[$i . '.assister'] ?? null,
                    $event['data']['hitgroup'] ?? null,
                ),
            ],
            $event['type'] === EventNormalizer::ROUND_END => [
                MatchRoundEnded::NAME,
                new MatchRoundEnded(
                    $server->id,
                    (string) $event['data']['winner'],
                    $event['data']['scores'],
                    $event['data']['match_id'] ?? null,
                    $event['data']['round'] ?? null,
                    $event['data']['map'] ?? null,
                    $event['at'],
                ),
            ],
            in_array($event['type'], EventNormalizer::SANCTIONS, true) && $event['identity'] !== null => [
                PlayerSanctionReported::NAME,
                new PlayerSanctionReported(
                    $server->id,
                    $event['identity'],
                    $event['data']['type'] ?? 'ban',
                    str_ends_with($event['type'], '.lifted'),
                    $event['data']['reason'] ?? '',
                    $event['data']['duration'] ?? 0,
                    self::ref($event['data']['admin'] ?? null),
                    $event['data']['admin_name'] ?? null,
                    $event['data']['source'] ?? null,
                    $event['data']['ref'] ?? null,
                    $event['at'],
                    $event['id'],
                    $players[$i . '.player'] ?? null,
                    $players[$i . '.admin'] ?? null,
                ),
            ],
            default => null,
        };
    }

    private static function ref(mixed $wire): ?IdentityRef
    {
        return is_array($wire) && isset($wire['type'], $wire['value'])
            ? new IdentityRef((string) $wire['type'], (string) $wire['value'])
            : null;
    }

    private static function time(mixed $raw): DateTimeImmutable
    {
        try {
            return match (true) {
                is_int($raw) || is_string($raw) && ctype_digit($raw) => new DateTimeImmutable('@' . (int) $raw),
                is_string($raw) && $raw !== '' => new DateTimeImmutable($raw),
                default => new DateTimeImmutable(),
            };
        } catch (Throwable) {
            return new DateTimeImmutable();
        }
    }
}
