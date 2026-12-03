<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\PlayerIdentity;
use Throwable;

/**
 * Costly per-account view data (name decorations, badges, profile tabs), kept between requests until the data behind it changes.
 * Whoever changes such data calls changed($userId), or playersChanged($playerId) for a game player; a change only bumps the stamp.
 */
final class UserData
{
    public const TTL = 600;

    /** @var array<int, string> stamps read in this request */
    private static array $stamps = [];

    /** @var array<int, true> players whose accounts are renewed in one read, before the next stamp is read */
    private static array $pendingPlayers = [];

    private static bool $flushOnShutdown = false;

    public static function changed(int ...$userIds): void
    {
        foreach (array_unique($userIds) as $id) {
            if ($id > 0) {
                self::bump($id);
            }
        }
    }

    private static function bump(int $id): void
    {
        if (!function_exists('cache')) {
            return;
        }
        $stamp = bin2hex(random_bytes(6));
        try {
            cache()->set(self::stampKey($id), $stamp);
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — no cache: nothing was kept either.
        }
        self::$stamps[$id] = $stamp;
    }

    /**
     * `Behavior\Hook` of an entity that belongs to an account or a player: its create, update and delete renew that account.
     */
    public static function onEntity(object $event): void
    {
        $entity = property_exists($event, 'entity') ? $event->entity : null;
        if (!is_object($entity)) {
            return;
        }
        try {
            $user = isset($entity->user) && is_object($entity->user) ? (int) ( $entity->user->id ?? 0 ) : 0;
            $user = $user ?: ( isset($entity->userId) ? (int) $entity->userId : 0 );
            $user = $user ?: ( isset($entity->authorId) ? (int) $entity->authorId : 0 );
            if ($user > 0) {
                self::changed($user);
            }
            $player = isset($entity->player) && is_object($entity->player) ? (int) ( $entity->player->id ?? 0 ) : 0;
            $player = $player ?: ( isset($entity->playerId) ? (int) $entity->playerId : 0 );
            if ($player > 0) {
                self::playersChanged($player);
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a lazy relation that cannot load: the TTL renews it.
        }
    }

    /** Something every account's view rests on changed (a role's permissions, a module switched on or off). */
    public static function changedAll(): void
    {
        self::bump(0);
    }

    /**
     * The site accounts of these players changed; calls are batched and resolved in one query before the next stamp read or the response.
     */
    public static function playersChanged(int ...$playerIds): void
    {
        foreach ($playerIds as $id) {
            if ($id > 0) {
                self::$pendingPlayers[$id] = true;
            }
        }
        if (self::$pendingPlayers !== [] && !self::$flushOnShutdown) {
            self::$flushOnShutdown = true;
            register_shutdown_function(static fn() => self::flushPlayers());
        }
    }

    /** Renews the accounts of the players {@see playersChanged()} collected. */
    public static function flushPlayers(): void
    {
        $playerIds = array_keys(self::$pendingPlayers);
        self::$pendingPlayers = [];
        if ($playerIds === [] || !function_exists('db') || !function_exists('cache')) {
            return;
        }
        $users = [];
        try {
            foreach (db()
                ->select('external_ref')
                ->from('player_identities')
                ->where('type', PlayerIdentity::TYPE_USER)
                ->where('player_id', 'IN', new Parameter($playerIds))
                ->fetchAll() as $row) {
                if (ctype_digit((string) $row['external_ref'])) {
                    $users[] = (int) $row['external_ref'];
                }
            }
        } catch (Throwable) {
            return;
        }
        self::changed(...$users);
    }

    /**
     * `$compute()` once until any of `$userIds` changes (or {@see TTL} passes), in the current language.
     *
     * @template T
     * @param list<int> $userIds whose data the answer depends on
     * @param callable(): T $compute
     * @return T
     */
    public static function remember(string $name, array $userIds, callable $compute): mixed
    {
        if (!function_exists('cache')) {
            return $compute();
        }

        return cache()->callback(self::key($name, $userIds), $compute, self::TTL);
    }

    /**
     * {@see remember()} for each of many accounts on its own: one read of the store for all of them, and
     * `$compute` once for those not kept — a list's rows, each renewed when its account changes.
     *
     * @template T
     * @param list<int> $userIds
     * @param callable(list<int>): array<int, T> $compute answers for the accounts given it (the misses)
     * @return array<int, T>
     */
    public static function rememberEach(string $name, array $userIds, callable $compute): array
    {
        $userIds = array_values(array_unique(array_filter($userIds, static fn(int $id): bool => $id > 0)));
        if ($userIds === [] || !function_exists('cache')) {
            return $userIds === [] ? [] : $compute($userIds);
        }
        self::readStamps($userIds);
        $keys = [];
        foreach ($userIds as $id) {
            $keys[$id] = self::key($name, [$id]);
        }
        $cache = cache();
        $kept = $cache instanceof \Flute\Core\Cache\AbstractCacheDriver ? $cache->many(array_values($keys)) : [];
        $out = [];
        $missing = [];
        foreach ($keys as $id => $key) {
            if (array_key_exists($key, $kept)) {
                $out[$id] = $kept[$key];
            } else {
                $missing[] = $id;
            }
        }
        if ($missing !== []) {
            foreach ($compute($missing) as $id => $value) {
                $out[$id] = $value;
                try {
                    $cache->set($keys[$id], $value, self::TTL);
                } catch (Throwable) {
                    // @mago-expect lint:no-empty-catch-clause — not kept: asked again next time.
                }
            }
        }

        return $out;
    }

    /** @param list<int> $userIds */
    private static function key(string $name, array $userIds): string
    {
        $parts = ['all-' . self::stamp(0)];
        foreach ($userIds as $id) {
            $parts[] = $id . '-' . self::stamp($id);
        }
        $lang = function_exists('app') ? (string) app()->getLang() : '';

        return 'userdata.' . $name . '.' . implode('.', $parts) . '.' . $lang;
    }

    /** @param list<int> $userIds the stamps of many accounts in one read */
    private static function readStamps(array $userIds): void
    {
        if (self::$pendingPlayers !== []) {
            self::flushPlayers();
        }
        $cache = cache();
        $todo = array_values(array_filter([0, ...$userIds], static fn(int $id): bool => !isset(self::$stamps[$id])));
        if ($todo === [] || !$cache instanceof \Flute\Core\Cache\AbstractCacheDriver) {
            return;
        }
        $found = $cache->many(array_map(self::stampKey(...), $todo));
        foreach ($todo as $id) {
            $stamp = $found[self::stampKey($id)] ?? null;
            self::$stamps[$id] = is_string($stamp) ? $stamp : '0';
        }
    }

    private static function stamp(int $id): string
    {
        if (self::$pendingPlayers !== []) {
            self::flushPlayers();
        }
        if ($id < 0) {
            return '0';
        }
        if (!isset(self::$stamps[$id])) {
            $stamp = cache()->get(self::stampKey($id));
            self::$stamps[$id] = is_string($stamp) ? $stamp : '0';
        }

        return self::$stamps[$id];
    }

    private static function stampKey(int $id): string
    {
        return 'userdata.stamp.' . $id;
    }
}
