<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Contracts\PlayerIdentityResolver;
use Flute\Core\Players\Contracts\ResolvesInBatch;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Support\RequestMemo;
use Flute\Core\Support\UserData;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

final class PlayerService
{
    public function __construct(
        private readonly SurfaceRegistry $registry,
    ) {
    }

    public function normalizeRef(IdentityRef $ref): ?IdentityRef
    {
        if ($ref->type === PlayerIdentity::TYPE_STEAM) {
            $steam64 = SteamId::toSteam64($ref->value);

            return $steam64 === null ? null : new IdentityRef($ref->type, $steam64, $ref->meta);
        }

        if (in_array($ref->type, [PlayerIdentity::TYPE_MINECRAFT, PlayerIdentity::TYPE_MINECRAFT_OFFLINE], true)) {
            $hex = strtolower(str_replace('-', '', trim($ref->value)));
            if (!preg_match('/^[0-9a-f]{32}$/', $hex)) {
                return null;
            }

            $uuid = implode('-', [
                substr($hex, 0, 8),
                substr($hex, 8, 4),
                substr($hex, 12, 4),
                substr($hex, 16, 4),
                substr($hex, 20),
            ]);

            return new IdentityRef($ref->type, $uuid, $ref->meta);
        }

        $value = trim($ref->value);

        return $value === '' ? null : new IdentityRef($ref->type, $value, $ref->meta);
    }

    public function resolveIdentity(IdentityRef $ref): ?PlayerIdentity
    {
        foreach ($this->registry->providersAs(
            SurfaceKeys::PLAYER_IDENTITY_RESOLVER,
            PlayerIdentityResolver::class,
        ) as $resolver) {
            if ($resolver->supports($ref)) {
                $identity = $resolver->resolve($ref);
                if ($identity !== null) {
                    return $identity;
                }
            }
        }

        $normalized = $this->normalizeRef($ref);
        if ($normalized === null) {
            return null;
        }

        $key = $normalized->type . "\0" . mb_strtolower($normalized->value);
        // A cleaned heap (a worker's new request, a reset database) may have lost or replaced the row.
        if (isset(self::$identities[$key]) && orm()->getHeap()->has(self::$identities[$key])) {
            return self::$identities[$key];
        }
        $identity = RequestMemo::remember(self::MISSES, $key, static fn(): ?PlayerIdentity => PlayerIdentity::findOne([
            'type' => $normalized->type,
            'externalRef' => $normalized->value,
        ]));
        if ($identity !== null) {
            RequestMemo::forget(self::MISSES, $key);
            self::$identities[$key] = $identity;
        }

        return $identity;
    }

    private const MISSES = 'players.identity-misses';

    /** Also renews what profiles keep about the account: Cycle allows a single Hook per entity. */
    public static function identityChanged(?object $event = null): void
    {
        RequestMemo::forget(self::MISSES);
        self::$identities = [];
        if ($event !== null) {
            UserData::onEntity($event);
        }
    }

    /**
     * @var array<string, PlayerIdentity>
     */
    private static array $identities = [];

    public function resolvePlayer(IdentityRef $ref): ?Player
    {
        return $this->resolveIdentity($ref)?->player;
    }

    /**
     * The player still carrying a name the account got from outside follows the rename: the old name, the login
     * (taken at link time when the name was empty) or the Steam name the account was registered with (both left
     * behind by a rename made before players followed one). A name of its own stays.
     */
    public function accountRenamed(User $user, string $previous): void
    {
        if ($previous === $user->name) {
            return;
        }

        $inherited = [$previous, $user->login, $user->getSocialNetwork('Steam')?->name];
        // Every player the account card can open, the one found through Steam as well.
        foreach ($this->playersOf($user) as $player) {
            if (isset($player->id) && in_array($player->name, $inherited, true)) {
                $player->name = $user->name;
                $player->saveOrFail();
            }
        }
    }

    /**
     * @param array<array-key, IdentityRef> $refs
     * @return array<array-key, ?Player>
     */
    public function resolveMany(array $refs): array
    {
        $players = array_map(static fn(): ?Player => null, $refs);
        $left = $refs;
        foreach ($this->registry->providersAs(
            SurfaceKeys::PLAYER_IDENTITY_RESOLVER,
            PlayerIdentityResolver::class,
        ) as $resolver) {
            $supported = array_filter($left, $resolver->supports(...));
            if ($supported === []) {
                continue;
            }
            $found = $resolver instanceof ResolvesInBatch
                ? $resolver->resolveMany($supported)
                : array_map($resolver->resolve(...), $supported);
            foreach ($supported as $key => $_) {
                $identity = $found[$key] ?? null;
                if ($identity instanceof PlayerIdentity) {
                    $players[$key] = $identity->player;
                    unset($left[$key]);
                }
            }
        }

        $wanted = [];
        foreach ($left as $key => $ref) {
            $normalized = $this->normalizeRef($ref);
            if ($normalized !== null) {
                $wanted[$normalized->type][mb_strtolower($normalized->value)][] = $key;
            }
        }

        foreach ($wanted as $type => $keysByValue) {
            $identities = PlayerIdentity::query()
                ->load('player')
                ->where('type', (string) $type)
                ->where('externalRef', 'in', new Parameter(array_map(strval(...), array_keys($keysByValue))))
                ->fetchAll();
            foreach ($identities as $identity) {
                foreach ($keysByValue[mb_strtolower($identity->externalRef)] ?? [] as $key) {
                    $players[$key] = $identity->player;
                }
            }
        }

        return $players;
    }

    /**
     * @var array<int, User|null>
     */
    private static array $linkedUsers = [];

    /**
     * An account with none gets one transient, unsaved Player.
     *
     * @return list<Player>
     */
    public function playersOf(User $user): array
    {
        $refs = [new IdentityRef(PlayerIdentity::TYPE_USER, (string) $user->id)];
        $steam = $user->getSocialNetwork('Steam')?->value;
        if (is_string($steam) && $steam !== '') {
            $refs[] = new IdentityRef(PlayerIdentity::TYPE_STEAM, $steam);
        }

        $players = [];
        foreach ($refs as $ref) {
            $player = $this->resolvePlayer($ref);
            if ($player instanceof Player) {
                $players[$player->id] = $player;
            }
        }

        if ($players !== []) {
            return array_values($players);
        }

        $transient = new Player();
        $transient->name = $user->name;
        foreach ($refs as $ref) {
            $normalized = $this->normalizeRef($ref);
            if ($normalized === null) {
                continue;
            }
            $identity = new PlayerIdentity();
            $identity->player = $transient;
            $identity->type = $normalized->type;
            $identity->externalRef = $normalized->value;
            $transient->identities[] = $identity;
        }

        return [$transient];
    }

    /**
     * Unlike playersOf(), no transient player for an account that has played nowhere.
     *
     * @param list<User> $users
     * @return array<int, list<Player>> by user id
     */
    public function playersOfMany(array $users): array
    {
        $refs = [];
        $out = [];
        foreach ($users as $user) {
            $out[$user->id] = [];
            $refs[$user->id . ':user'] = new IdentityRef(PlayerIdentity::TYPE_USER, (string) $user->id);
            $steam = $user->getSocialNetwork('Steam')?->value;
            if (is_string($steam) && $steam !== '') {
                $refs[$user->id . ':steam'] = new IdentityRef(PlayerIdentity::TYPE_STEAM, $steam);
            }
        }
        foreach ($refs === [] ? [] : $this->resolveMany($refs) as $key => $player) {
            if ($player instanceof Player) {
                $out[(int) $key][$player->id] = $player;
            }
        }

        return array_map('array_values', $out);
    }

    /**
     * Also warms the linkedUser() memo for these players.
     *
     * @param list<Player> $players stored players
     * @return array<int, ?User> by player id
     */
    public static function linkedUsers(array $players): array
    {
        return self::linkedUsersById(array_map(static fn(Player $player): int => $player->id, $players));
    }

    public static function linkedUserOf(int $playerId): ?User
    {
        return self::linkedUsersById([$playerId])[$playerId] ?? null;
    }

    public static function forgetLinkedUsers(): void
    {
        self::$linkedUsers = [];
    }

    /**
     * @param list<int> $ids
     * @return array<int, ?User>
     */
    private static function linkedUsersById(array $ids): array
    {
        $missing = array_values(array_diff($ids, array_keys(self::$linkedUsers)));

        if ($missing !== []) {
            $owners = [];
            foreach (db()
                ->select('player_id', 'external_ref')
                ->from('player_identities')
                ->where('type', PlayerIdentity::TYPE_USER)
                ->where('player_id', 'IN', new Parameter($missing))
                ->fetchAll() as $row) {
                if (ctype_digit((string) $row['external_ref'])) {
                    $owners[(int) $row['player_id']] ??= (int) $row['external_ref'];
                }
            }

            $users = [];
            foreach ($owners === []
                ? []
                : User::findAll(['id' => ['in' => new Parameter(array_values($owners))]]) as $user) {
                $users[$user->id] = $user;
            }
            foreach ($missing as $id) {
                self::$linkedUsers[$id] = $users[$owners[$id] ?? 0] ?? null;
            }
        }

        return array_intersect_key(self::$linkedUsers, array_flip($ids));
    }

    public static function linkedUser(Player $player): ?User
    {
        if (!isset($player->id)) {
            // Transient player from playersOf(): the identities live in memory only.
            $ref = $player->identityOf(PlayerIdentity::TYPE_USER)?->externalRef;

            return $ref !== null && ctype_digit($ref) ? user()->find((int) $ref) : null;
        }

        if (array_key_exists($player->id, self::$linkedUsers)) {
            return self::$linkedUsers[$player->id];
        }

        $found = null;
        // Identities a caller already loaded on the player are not read again.
        $identities = $player->identities !== []
            ? $player->identities
            : PlayerIdentity::findAll(['player_id' => $player->id, 'type' => PlayerIdentity::TYPE_USER]);
        foreach ($identities as $identity) {
            if ($identity->type === PlayerIdentity::TYPE_USER && ctype_digit($identity->externalRef)) {
                $user = User::findByPK((int) $identity->externalRef);
                if ($user instanceof User) {
                    $found = $user;

                    break;
                }
            }
        }

        return self::$linkedUsers[$player->id] = $found;
    }

    public function findOrCreate(IdentityRef $ref, ?string $name = null): ?Player
    {
        $normalized = $this->normalizeRef($ref);
        if ($normalized === null) {
            return null;
        }

        $identity = $this->resolveIdentity($normalized);
        if ($identity !== null) {
            return $identity->player;
        }

        try {
            return Player::transact(static function () use ($normalized, $name): Player {
                $player = new Player();
                $player->name = $name;
                $player->saveOrFail();

                $identity = new PlayerIdentity();
                $identity->player = $player;
                $identity->type = $normalized->type;
                $identity->externalRef = $normalized->value;
                $identity->meta = $normalized->meta === [] ? null : $normalized->meta;
                $identity->saveOrFail();
                self::identityChanged();

                return $player;
            });
        } catch (\Throwable $e) {
            // Lost a concurrent findOrCreate: the unique (type, external_ref) index rolled our orphan back; the winner's row is the answer.
            $identity = $this->resolveIdentity($normalized);
            if ($identity !== null) {
                return $identity->player;
            }

            throw $e;
        }
    }

    /**
     * @param array<array-key, IdentityRef> $refs
     * @param array<array-key, ?string> $names by the same keys
     * @return array<array-key, ?Player>
     */
    public function findOrCreateMany(array $refs, array $names = []): array
    {
        $players = $this->resolveMany($refs);

        $new = [];
        foreach ($players as $key => $player) {
            $normalized = $player === null ? $this->normalizeRef($refs[$key]) : null;
            if ($normalized !== null) {
                $new[$normalized->type . ':' . mb_strtolower($normalized->value)] ??= [
                    $normalized,
                    $names[$key] ?? null,
                ];
            }
        }
        if ($new === []) {
            return $players;
        }
        $new = array_values($new);

        $database = db();
        $database->begin();
        try {
            // Players have no natural key: the rows go in under a throwaway name
            // that gives their ids back, and get the real one before the commit.
            $now = new DateTimeImmutable('@' . time());
            $token = bin2hex(random_bytes(8)) . ':';
            $database
                ->insert('players')
                ->values(array_map(static fn(int $i): array => [
                    'name' => $token . $i,
                    'created_at' => $now,
                    'last_seen_at' => $now,
                ], array_keys($new)))
                ->run();

            $identities = $parameters = [];
            foreach ($database
                ->select('id', 'name')
                ->from('players')
                ->where('last_seen_at', $now)
                ->where('name', 'like', $token . '%')
                ->run()
                ->fetchAll() as $row) {
                [$ref, $name] = $new[(int) substr((string) $row['name'], strlen($token))];
                $identities[] = [
                    'player_id' => (int) $row['id'],
                    'type' => $ref->type,
                    'external_ref' => $ref->value,
                    'meta' => $ref->meta === []
                        ? null
                        : json_encode($ref->meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'created_at' => $now,
                ];
                array_push($parameters, (int) $row['id'], $name);
            }
            $database->insert('player_identities')->values($identities)->run();
            self::identityChanged();
            $database->update(
                'players',
                [
                    'name' => new Fragment(
                        'CASE id' . str_repeat(' WHEN ? THEN ?', count($identities)) . ' END',
                        ...$parameters,
                    ),
                    'last_seen_at' => null,
                ],
                ['id' => new Parameter(array_column($identities, 'player_id'))],
            )->run();
            $database->commit();
        } catch (\Throwable) {
            // Someone created one of these identities first: each ref settles on its own below.
            $database->rollback();
        }

        $missing = array_filter($players, static fn(?Player $player): bool => $player === null);
        foreach ($this->resolveMany(array_intersect_key($refs, $missing)) as $key => $player) {
            $players[$key] = $player ?? $this->findOrCreate($refs[$key], $names[$key] ?? null);
        }

        return $players;
    }

    public function attach(Player $player, IdentityRef $ref): ?PlayerIdentity
    {
        $normalized = $this->normalizeRef($ref);
        if ($normalized === null) {
            return null;
        }

        $existing = PlayerIdentity::findOne([
            'type' => $normalized->type,
            'externalRef' => $normalized->value,
        ]);
        if ($existing !== null) {
            return $existing->player->id === $player->id ? $existing : null;
        }

        $identity = new PlayerIdentity();
        $identity->player = $player;
        $identity->type = $normalized->type;
        $identity->externalRef = $normalized->value;
        $identity->meta = $normalized->meta === [] ? null : $normalized->meta;
        $identity->save();
        self::identityChanged();

        return $identity;
    }
}
