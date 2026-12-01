<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink;

use Closure;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use InvalidArgumentException;

/**
 * Identity types a plugin may send, as {type, value} or compact `type:value`; `user` is never accepted.
 * Core ships steam, minecraft and their offline variants; modules add types with register().
 *
 * A type is *verified* when the game platform authenticates it (Steam, Mojang)
 * and *unverified* when anyone can claim it (offline-mode names). The server's
 * `link_auth_mode` decides which kind it may send.
 */
final class LinkIdentity
{
    public const SETTING_AUTH_MODE = 'link_auth_mode';
    public const MODE_ONLINE = 'online';
    public const MODE_OFFLINE = 'offline';
    public const MODE_OFFLINE_PROTECTED = 'offline_protected';
    /** Both kinds on one server (CS 1.6 with ReUnion): unverified ids never act as their account. */
    public const MODE_MIXED = 'mixed';
    public const MODES = [self::MODE_ONLINE, self::MODE_MIXED, self::MODE_OFFLINE, self::MODE_OFFLINE_PROTECTED];

    private const GENERIC = '/^[A-Za-z0-9:_.\-]{1,64}$/';

    /** Server games whose plugin reports Steam ids only. */
    private const STEAM_ONLY_GAMES = ['730', '240', '440', '550', '4000', '252490'];

    /** Server games with offline clients but never both kinds on one server. */
    private const SINGLE_KIND_GAMES = ['minecraft'];

    /** @var array<string, Closure(string): ?string> */
    private array $types = [];

    /** @var array<string, true> */
    private array $unverified = [];

    /** @var array<string, string> server game (`servers.mod`) => the type its players are known by */
    private array $games = [];

    public function __construct(
        private readonly PlayerService $players,
    ) {
        $this->types[PlayerIdentity::TYPE_STEAM] =
            fn(string $value): ?string => $this->players->normalizeRef(new IdentityRef(
                PlayerIdentity::TYPE_STEAM,
                $value,
            ))?->value;
        // Mojang ids are v4, offline ids are v3 (MD5 of "OfflinePlayer:<name>"): a v3 id can never pass as online.
        $this->types[PlayerIdentity::TYPE_MINECRAFT] = fn(string $value): ?string => $this->uuid($value, false);
        $this->types[PlayerIdentity::TYPE_MINECRAFT_OFFLINE] = fn(string $value): ?string => $this->uuid($value, true);
        $this->unverified[PlayerIdentity::TYPE_MINECRAFT_OFFLINE] = true;
        // Kept as the server reports it: the value depends on that server's ReUnion setup, not on Steam.
        $this->types[PlayerIdentity::TYPE_STEAM_OFFLINE] = static fn(string $value): ?string => preg_match(
            '/^(STEAM|VALVE)_[0-5]:[01]:\d{1,10}$/',
            $value = strtoupper(trim($value)),
        )
                ? $value
                : null;
        $this->unverified[PlayerIdentity::TYPE_STEAM_OFFLINE] = true;
    }

    /**
     * @param null|callable(string): ?string $normalize value → canonical value, null = invalid;
     *                                               default accepts `[A-Za-z0-9:_.-]{1,64}` as is
     * @param bool $verified false when players can claim the value freely (cracked / offline clients)
     * @param list<string> $games server games (`servers.mod`) whose players are known by this type when no game
     *                            adapter says otherwise
     */
    public function register(string $type, ?callable $normalize = null, bool $verified = true, array $games = []): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]{1,31}$/', $type) || $type === PlayerIdentity::TYPE_USER) {
            throw new InvalidArgumentException("Invalid identity type '{$type}'.");
        }

        $this->types[$type] = $normalize !== null
            ? Closure::fromCallable($normalize)
            : static fn(string $v): ?string => preg_match(self::GENERIC, trim($v)) ? trim($v) : null;

        if ($verified) {
            unset($this->unverified[$type]);
        } else {
            $this->unverified[$type] = true;
        }

        foreach ($games as $game) {
            $this->games[strtolower(trim($game))] = $type;
        }
    }

    /** The type a module registered for this server game; null = the core default. */
    public function typeForGame(string $game): ?string
    {
        return $this->games[strtolower(trim($game))] ?? null;
    }

    /**
     * Auth modes that fit the server's game, in {@see self::MODES} order; the stored mode always stays listed.
     *
     * @return list<string>
     */
    public function modesFor(Server $server): array
    {
        $type = $this->typeForGame($server->mod);
        $modes = match (true) {
            $type !== null => $this->isVerified($type)
                ? [self::MODE_ONLINE]
                : [self::MODE_OFFLINE, self::MODE_OFFLINE_PROTECTED],
            in_array($server->mod, self::STEAM_ONLY_GAMES, true) => [self::MODE_ONLINE],
            in_array($server->mod, self::SINGLE_KIND_GAMES, true) => [
                self::MODE_ONLINE,
                self::MODE_OFFLINE,
                self::MODE_OFFLINE_PROTECTED,
            ],
            default => self::MODES,
        };
        $modes[] = self::authMode($server);

        return array_values(array_intersect(self::MODES, $modes));
    }

    public function isVerified(string $type): bool
    {
        return !isset($this->unverified[$type]);
    }

    public static function authMode(Server $server): string
    {
        $mode = $server->getSetting(self::SETTING_AUTH_MODE);

        return in_array($mode, self::MODES, true) ? $mode : self::MODE_ONLINE;
    }

    /** Online servers send only verified types, offline servers only unverified ones, mixed servers both. */
    public function acceptsOn(Server $server, IdentityRef $ref): bool
    {
        $mode = self::authMode($server);

        return $mode === self::MODE_MIXED || $this->isVerified($ref->type) === ( $mode === self::MODE_ONLINE );
    }

    /**
     * May this identity act as its linked account here (sign-in link, balance, menu as the user)?
     * Unverified names only on a server whose admin vouches for an auth plugin.
     */
    public function trustsAccount(Server $server, IdentityRef $ref): bool
    {
        return $this->isVerified($ref->type) || self::authMode($server) === self::MODE_OFFLINE_PROTECTED;
    }

    public function tryParseFor(Server $server, mixed $raw): ?IdentityRef
    {
        $ref = $this->tryParse($raw);

        return $ref !== null && $this->acceptsOn($server, $ref) ? $ref : null;
    }

    public function parseFor(Server $server, mixed $raw): IdentityRef
    {
        $ref = $this->parse($raw);
        if (!$this->acceptsOn($server, $ref)) {
            throw ApiException::badRequest(
                "Identity type '{$ref->type}' does not match this server's auth mode ("
                . self::authMode($server)
                . ').',
            );
        }

        return $ref;
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_keys($this->types);
    }

    public function tryParse(mixed $raw): ?IdentityRef
    {
        if (is_string($raw) && str_contains($raw, ':')) {
            [$type, $value] = explode(':', $raw, 2);
            $raw = ['type' => $type, 'value' => $value];
        }

        if (!is_array($raw) || !is_string($raw['type'] ?? null) || !is_scalar($raw['value'] ?? null)) {
            return null;
        }

        $type = strtolower(trim($raw['type']));
        $normalize = $this->types[$type] ?? null;
        $value = $normalize !== null ? $normalize((string) $raw['value']) : null;

        return $value !== null && $value !== '' ? new IdentityRef($type, $value) : null;
    }

    public function parse(mixed $raw): IdentityRef
    {
        return $this->tryParse($raw) ?? throw ApiException::badRequest('A valid player identity is required.');
    }

    private function uuid(string $value, bool $offline): ?string
    {
        $uuid = $this->players->normalizeRef(new IdentityRef(PlayerIdentity::TYPE_MINECRAFT, $value))?->value;
        if ($uuid === null) {
            return null;
        }

        return ( $uuid[14] === '3' ) === $offline ? $uuid : null;
    }

    /** @return array{type: string, value: string} */
    public static function toWire(IdentityRef $ref): array
    {
        return ['type' => $ref->type, 'value' => $ref->value];
    }
}
