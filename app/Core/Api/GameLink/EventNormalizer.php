<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Events\PlayerKilled;
use Flute\Core\Players\Values\IdentityRef;

/**
 * Brings what game plugins send to one canonical payload, so listeners read one shape.
 * Canonical keys are typed and cut to size; keys the payload does not name pass through as sent.
 */
final class EventNormalizer
{
    public const QUIT = 'player.quit';
    public const DEATH = 'player.death';
    /** What a player did since the plugin last told: counters to add, never totals. */
    public const STATS = 'player.stats';
    public const ROUND_END = 'round.end';
    public const MATCH_START = 'match.start';
    public const MATCH_END = 'match.end';
    public const BAN_ISSUED = 'ban.issued';
    public const BAN_LIFTED = 'ban.lifted';
    public const COMMS_ISSUED = 'comms.issued';
    public const COMMS_LIFTED = 'comms.lifted';
    /** The game world was reset; an untrusted signal, the core does nothing with it. */
    public const WIPE = 'wipe';
    public const SANCTIONS = [self::BAN_ISSUED, self::BAN_LIFTED, self::COMMS_ISSUED, self::COMMS_LIFTED];

    private const MAX_TEAMS = 8;
    private const MAX_TAGS = 8;
    private const MAX_COUNTERS = 32;
    private const WORD = '/^[a-z][a-z0-9_]{0,31}$/';

    public function __construct(
        private readonly LinkIdentity $identities,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     * @param ?IdentityRef $subject the event's own player: a bare id inside `data` is of the same type
     * @return array{type: string, data: array<array-key, mixed>}
     */
    public function normalize(Server $server, string $type, array $data, ?IdentityRef $subject = null): array
    {
        // Early plugins send 'wipes.done'.
        $type = $type === 'wipes.done' ? self::WIPE : $type;

        return [
            'type' => $type,
            'data' => match ($type) {
                self::QUIT => $this->quit($data),
                self::DEATH => $this->death($server, $data, $subject),
                self::STATS => self::typed($data, [
                    'counters' => self::counters($data['counters'] ?? null),
                    'match_id' => self::text($data['match_id'] ?? null, 64),
                    'round' => self::count($data['round'] ?? null),
                ]),
                self::ROUND_END => self::typed($data, [
                    'winner' => self::text($data['winner'] ?? null, 32) ?? '',
                    'reason' => self::text($data['reason'] ?? null, 64),
                    'scores' => self::scores($data['scores'] ?? null),
                    'match_id' => self::text($data['match_id'] ?? null, 64),
                    'round' => self::count($data['round'] ?? null),
                    'map' => self::text($data['map'] ?? null, 64),
                ]),
                self::MATCH_START => self::typed($data, [
                    'match_id' => self::text($data['match_id'] ?? null, 64),
                    'map' => self::text($data['map'] ?? null, 64),
                    'teams' => is_array($data['teams'] ?? null) ? self::teams($data['teams']) : null,
                ]),
                self::MATCH_END => self::typed($data, [
                    'match_id' => self::text($data['match_id'] ?? null, 64),
                    'winner' => self::text($data['winner'] ?? null, 32),
                    'scores' => self::scores($data['scores'] ?? null),
                ]),
                self::BAN_ISSUED, self::BAN_LIFTED, self::COMMS_ISSUED, self::COMMS_LIFTED => $this->sanction(
                    $server,
                    $type,
                    $data,
                    $subject,
                ),
                self::WIPE => self::typed($data, [
                    'at' => self::text($data['at'] ?? null, 32),
                    'type' => self::text($data['type'] ?? null, 24),
                    'map' => self::text($data['map'] ?? null, 64),
                    'size' => self::count($data['size'] ?? null),
                    'seed' => self::text($data['seed'] ?? null, 32),
                    'blueprints' => is_bool($data['blueprints'] ?? null) ? $data['blueprints'] : null,
                ]),
                default => $data,
            },
        ];
    }

    /**
     * Teams of a match as the sync and `match.start` carry them.
     *
     * @param array<mixed> $raw
     * @return list<array{key: string, name: string, score: int}>
     */
    public static function teams(array $raw): array
    {
        $teams = [];
        foreach (array_slice($raw, 0, self::MAX_TEAMS) as $team) {
            $key = is_array($team) ? self::text($team['key'] ?? null, 16) : null;
            if ($key !== null) {
                $teams[] = [
                    'key' => $key,
                    'name' => self::text($team['name'] ?? null, 64) ?? $key,
                    'score' => is_int($team['score'] ?? null) ? $team['score'] : 0,
                ];
            }
        }

        return $teams;
    }

    public static function text(mixed $value, int $max): ?string
    {
        $value = is_string($value) || is_int($value) ? trim((string) $value) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    public static function count(mixed $value): ?int
    {
        return match (true) {
            is_int($value) && $value >= 0 => $value,
            is_string($value) && ctype_digit($value) && strlen($value) <= 9 => (int) $value,
            default => null,
        };
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private function quit(array $data): array
    {
        $seconds = $data['seconds'] ?? $data['duration'] ?? $data['session_seconds'] ?? null;
        unset($data['duration'], $data['session_seconds']);

        return self::typed($data, [
            'seconds' => self::count($seconds),
            'reason' => self::text($data['reason'] ?? null, 64),
        ]);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private function death(Server $server, array $data, ?IdentityRef $victim): array
    {
        $attacker = $data['attacker'] ?? $data['killer'] ?? null;
        $name = $data['attacker_name'] ?? $data['killer_name'] ?? null;
        unset($data['killer'], $data['killer_name']);

        return self::typed($data, [
            'attacker' => $this->identity($server, $attacker, $victim),
            'attacker_name' => self::text($name, 64),
            'assister' => $this->identity($server, $data['assister'] ?? null, $victim),
            'weapon' => self::text($data['weapon'] ?? null, 64) ?? '',
            'headshot' => filter_var($data['headshot'] ?? false, FILTER_VALIDATE_BOOL),
            'hitgroup' => in_array($data['hitgroup'] ?? null, PlayerKilled::HITGROUPS, true) ? $data['hitgroup'] : null,
            'tags' => self::tags($data['tags'] ?? null) ?: null,
            'match_id' => self::text($data['match_id'] ?? null, 64),
            'round' => self::count($data['round'] ?? null),
        ]);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private function sanction(Server $server, string $type, array $data, ?IdentityRef $player): array
    {
        $kind = self::text($data['type'] ?? $data['kind'] ?? null, 16);
        $seconds =
            self::count($data['duration'] ?? null)
            ?? ( ( $minutes = self::count($data['minutes'] ?? null) ) !== null ? $minutes * 60 : null );
        unset($data['kind'], $data['minutes']);

        $issued = $type === self::BAN_ISSUED || $type === self::COMMS_ISSUED;
        $comms = $type === self::COMMS_ISSUED || $type === self::COMMS_LIFTED;
        $kinds = $issued ? ['gag', 'mute'] : ['gag', 'mute', 'all'];

        return self::typed($data, [
            'type' => $comms ? ( in_array($kind, $kinds, true) ? $kind : ( $issued ? 'gag' : 'all' ) ) : null,
            'reason' => $issued ? self::text($data['reason'] ?? null, 255) ?? '' : null,
            'duration' => $issued ? $seconds ?? 0 : null,
            'admin' => $this->identity($server, $data['admin'] ?? null, $player),
            'admin_name' => self::text($data['admin_name'] ?? null, 64),
            'source' => self::text($data['source'] ?? null, 32),
            'ref' => self::text($data['ref'] ?? null, 64),
        ]);
    }

    /** @return array{type: string, value: string}|null */
    private function identity(Server $server, mixed $raw, ?IdentityRef $sameTypeAs): ?array
    {
        if (is_int($raw) || is_string($raw) && !str_contains($raw, ':')) {
            $raw = $sameTypeAs !== null ? ['type' => $sameTypeAs->type, 'value' => (string) $raw] : null;
        }

        $ref = $this->identities->tryParseFor($server, $raw);

        return $ref !== null ? LinkIdentity::toWire($ref) : null;
    }

    /** @return list<string> */
    private static function tags(mixed $raw): array
    {
        $tags = [];
        foreach (is_array($raw) ? $raw : [] as $tag) {
            if (is_string($tag) && preg_match(self::WORD, $tag) === 1) {
                $tags[$tag] = true;
            }
        }

        return array_slice(array_keys($tags), 0, self::MAX_TAGS);
    }

    /** @return array<string, int> positive numbers only: a counter that did not move is not sent */
    private static function counters(mixed $raw): array
    {
        $counters = [];
        foreach (is_array($raw) ? $raw : [] as $name => $n) {
            $n = self::count($n);
            if (
                is_string($name)
                && preg_match(self::WORD, $name) === 1
                && $n !== null
                && $n > 0
                && $n < 1_000_000_000
            ) {
                $counters[$name] = $n;
            }
        }

        return array_slice($counters, 0, self::MAX_COUNTERS, true);
    }

    /** @return array<string, int> */
    private static function scores(mixed $raw): array
    {
        $scores = [];
        foreach (is_array($raw) ? array_slice($raw, 0, self::MAX_TEAMS, true) : [] as $team => $score) {
            $team = self::text($team, 16);
            if ($team !== null && is_int($score)) {
                $scores[$team] = $score;
            }
        }

        return $scores;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, mixed> $canonical null = the key is absent
     * @return array<array-key, mixed>
     */
    private static function typed(array $data, array $canonical): array
    {
        foreach ($canonical as $key => $value) {
            if ($value === null) {
                unset($data[$key]);
            } else {
                $data[$key] = $value;
            }
        }

        return $data;
    }
}
