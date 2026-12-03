<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink;

use DateTimeImmutable;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Database\Entities\LinkCode;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Recipients\SteamRecipientResolver;
use Flute\Core\Players\Events\PlayerLinked;
use Flute\Core\Players\PlayerMergeService;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Resilience\Locks;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Support\ElapsedTime;
use Throwable;

/**
 * Game identity ↔ site account: link codes, attaching an identity, one-time sign-in links, the identity-to-user lookup.
 * Claiming a code in game and the owner's answer live in {@see LinkClaims}.
 */
final class LinkAccounts
{
    public const CODE_TTL = 600;
    public const LOGIN_TTL = 120;
    public const SETTING_ALLOW_LOGIN = 'link_allow_login';

    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const CODE_LENGTH = 8;

    public function __construct(
        private readonly PlayerService $players,
    ) {
    }

    /** Site account linked to a game identity; temporary accounts do not count. */
    public function userFor(IdentityRef $identity): ?User
    {
        $player = $this->players->resolvePlayer($identity);
        $user = $player !== null ? PlayerService::linkedUser($player) : null;

        if ($user === null && $identity->type === PlayerIdentity::TYPE_STEAM) {
            $user = ( new SteamRecipientResolver() )->resolve($identity->value);
        }

        return $user instanceof User && !$user->isTemporary() ? $user : null;
    }

    /** Fresh code for the account; earlier unused codes die. */
    public function issueCode(User $user): LinkCode
    {
        db()->delete('link_codes', ['user_id' => $user->id, 'used_at' => null])->run();

        for ($try = 0;; $try++) {
            $code = new LinkCode();
            $code->code = self::randomCode();
            $code->user_id = $user->id;
            $code->expiresAt = ElapsedTime::shift(new DateTimeImmutable(), self::CODE_TTL);

            try {
                $code->saveOrFail();

                return $code;
            } catch (Throwable $e) {
                if ($try >= 2) {
                    throw $e;
                }
            }
        }
    }

    public function activeCode(User $user): ?LinkCode
    {
        $code = LinkCode::query()
            ->where('user_id', $user->id)
            ->where('usedAt', null)
            ->where('claimedAt', null)
            ->where('rejectedAt', null)
            ->where('expiresAt', '>', new DateTimeImmutable())
            ->orderBy('id', 'DESC')
            ->fetchOne();

        return $code instanceof LinkCode ? $code : null;
    }

    public static function isCodeShaped(string $code): bool
    {
        return (bool) preg_match('/^[' . self::CODE_ALPHABET . ']{' . self::CODE_LENGTH . '}$/', $code);
    }

    /**
     * Attach the game identity to the account's player. Idempotent for the same
     * account; refuses an identity that already belongs to someone else.
     *
     * @return ?PlayerLinked what to announce once the caller's transaction is committed
     *     (`PlayerLinked::announce()`); null when nothing new was linked or two players
     *     were merged (that one is `PlayerMerged`)
     */
    public function link(User $user, IdentityRef $identity, string $name = ''): ?PlayerLinked
    {
        $owner = $this->userFor($identity);
        if ($owner !== null) {
            if ($owner->id !== $user->id) {
                throw ApiException::alreadyLinked();
            }

            return null;
        }

        $userRef = new IdentityRef(PlayerIdentity::TYPE_USER, (string) $user->id);
        $userPlayer = $this->players->resolvePlayer($userRef);
        $gamePlayer = $this->players->resolvePlayer($identity);
        $name = mb_substr(trim($name), 0, 64) ?: null;

        $linked = null;
        if ($gamePlayer !== null && $userPlayer !== null && $gamePlayer->id !== $userPlayer->id) {
            app(PlayerMergeService::class)->merge($userPlayer, $gamePlayer, $user);
        } elseif ($gamePlayer !== null) {
            $linked = $this->players->attach($gamePlayer, $userRef) === null ? null : $gamePlayer;
        } elseif ($userPlayer !== null) {
            $linked = $this->players->attach($userPlayer, $identity) === null ? null : $userPlayer;
        } else {
            $player = $this->players->findOrCreate($identity, $name);
            if ($player !== null) {
                $linked = $this->players->attach($player, $userRef) === null ? null : $player;
            }
        }

        $this->rememberName($identity, $name);

        return $linked === null ? null : new PlayerLinked($linked->id, $user->id, $identity->type);
    }

    private function rememberName(IdentityRef $identity, ?string $name): void
    {
        $ref = $this->players->normalizeRef($identity);
        $row =
            $name !== null && $ref !== null
                ? PlayerIdentity::findOne(['type' => $ref->type, 'externalRef' => $ref->value])
                : null;

        if ($row instanceof PlayerIdentity && ( $row->meta['name'] ?? null ) !== $name) {
            $row->meta = [...( $row->meta ?? [] ), 'name' => $name];
            $row->save();
        }
    }

    /** @return array{url: string, expires_at: string} */
    public function loginUrl(IdentityRef $identity, Server $server): array
    {
        if (!$server->getSetting(self::SETTING_ALLOW_LOGIN)) {
            throw ApiException::loginDisabled();
        }

        $player = $this->players->resolvePlayer($identity);
        $user = $player !== null ? PlayerService::linkedUser($player) : null;
        if (!$user instanceof User || $user->isTemporary() || !self::linkedByCode($user, $identity)) {
            throw ApiException::notLinked();
        }
        if (self::isStaff($user)) {
            throw ApiException::loginDisabled();
        }

        $token = bin2hex(random_bytes(24));
        cache()->set($this->loginKey($token), ['user' => $user->id, 'server' => $server->id], self::LOGIN_TTL);
        app(AuditLogService::class)->record('gamelink.login_issued', 'user', $user->id, [
            'server_id' => $server->id,
            'identity' => $identity->type . ':' . $identity->value,
        ]);

        return [
            'url' => (string) url('/link/login/' . $token),
            'expires_at' => ElapsedTime::shift(new DateTimeImmutable(), self::LOGIN_TTL)->format(DATE_ATOM),
        ];
    }

    /** @return ?array{user: int, server: int} */
    public function pendingLogin(#[\SensitiveParameter] string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{48}$/', $token)) {
            return null;
        }

        $entry = cache()->get($this->loginKey($token));

        return (
            is_array($entry) && is_int($entry['user'] ?? null) && is_int($entry['server'] ?? null)
                ? ['user' => $entry['user'], 'server' => $entry['server']]
                : null
        );
    }

    /** @return ?array{user: int, server: int} */
    public function consumeLogin(#[\SensitiveParameter] string $token): ?array
    {
        $entry = $this->pendingLogin($token);
        if ($entry === null || Locks::acquire($this->loginKey($token), self::LOGIN_TTL) === null) {
            return null;
        }
        cache()->deleteImmediately($this->loginKey($token));

        return $entry;
    }

    public static function isStaff(User $user): bool
    {
        foreach ($user->getPermissions() as $permission) {
            $name = $permission->name;
            if ($name === 'admin' || str_starts_with($name, 'admin.') || str_starts_with($name, 'moderation.')) {
                return true;
            }
        }

        return false;
    }

    private static function linkedByCode(User $user, IdentityRef $identity): bool
    {
        return (
            db()
                ->select()
                ->from('link_codes')
                ->where('user_id', $user->id)
                ->where('identity_type', $identity->type)
                ->where('identity_value', $identity->value)
                ->where('used_at', '!=', null)
                ->where('conflict', false)
                ->count() > 0
        );
    }

    /** A server takes `/link` codes and the account has no game identity yet: worth nudging its owner. */
    public function needsLink(User $user): bool
    {
        $linkable = rep(Server::class)->select()->where('enabled', true)->where('connect_token', '!=', null)->count()
        > 0;

        return $linkable && $this->identitiesOf($user) === [];
    }

    /** @return list<PlayerIdentity> game identities linked to the account */
    public function identitiesOf(User $user): array
    {
        $player = $this->players->resolvePlayer(new IdentityRef(PlayerIdentity::TYPE_USER, (string) $user->id));
        if ($player === null) {
            return [];
        }

        $types = app(LinkIdentity::class)->types();

        return array_values(array_filter(
            iterator_to_array(PlayerIdentity::findAll(['player_id' => $player->id]), false),
            static fn(PlayerIdentity $i): bool => in_array($i->type, $types, true),
        ));
    }

    private function loginKey(#[\SensitiveParameter] string $token): string
    {
        return 'link.login.' . hash('sha256', $token);
    }

    private static function randomCode(): string
    {
        $out = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $out .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return $out;
    }
}
