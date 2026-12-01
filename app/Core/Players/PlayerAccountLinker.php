<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Modules\Auth\Events\SocialProviderAddedEvent;
use Flute\Core\Modules\Auth\Events\UserRegisteredEvent;
use Flute\Core\Players\Events\PlayerLinked;
use Flute\Core\Players\Events\PlayerUnlinked;
use Flute\Core\Players\Exceptions\UnlinkRefused;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Services\AuditLogService;
use Throwable;

/**
 * Every site account is a player from the moment it exists: on registration the
 * account gets its `user` identity — attached to the game player already known
 * by the account's game login, or on a fresh player. A Steam or Minecraft login
 * (at sign-up or bound later) is a game account too: the provider proved
 * ownership, so it joins the account's player without a code from the game.
 * Idempotent; a failure is logged and never blocks the sign-up —
 * `players:backfill` repairs whatever this missed.
 */
final class PlayerAccountLinker
{
    /** Sign-in provider key → the game identity its login proves. */
    private const GAME_LOGINS = [
        'Steam' => PlayerIdentity::TYPE_STEAM,
        'Minecraft' => PlayerIdentity::TYPE_MINECRAFT,
    ];

    public function __construct(
        private readonly PlayerService $players,
        private readonly AuditLogService $audit,
    ) {
    }

    public function onRegistered(UserRegisteredEvent $event): void
    {
        $user = $event->getUser();
        if ($user->isTemporary()) {
            return;
        }

        try {
            $this->link($user);
        } catch (Throwable $e) {
            logs()->warning('Player link on registration failed for user #' . $user->id . ': ' . $e->getMessage());
        }
    }

    public function onSocialBound(SocialProviderAddedEvent $event): void
    {
        $user = $event->getUser();
        $key = $event->getSocialNetwork()->key ?? null;
        if (!$user instanceof User || $user->isTemporary() || !isset(self::GAME_LOGINS[$key])) {
            return;
        }

        try {
            $this->link($user);
        } catch (Throwable $e) {
            logs()->warning($key . ' game account link failed for user #' . $user->id . ': ' . $e->getMessage());
        }
    }

    /** @return Player|null the player now holding the account, null when it was already linked */
    public function link(User $user): ?Player
    {
        $account = new IdentityRef(PlayerIdentity::TYPE_USER, (string) $user->id);
        $games = $this->gameLogins($user);
        $player = $this->players->resolvePlayer($account);
        $created = $player === null;

        foreach ($player === null ? $games : [] as $game) {
            $player = $this->players->resolvePlayer($game);
            if ($player !== null) {
                if ($this->players->attach($player, $account) !== null) {
                    PlayerLinked::announce(new PlayerLinked($player->id, $user->id, $game->type));
                }

                break;
            }
        }

        $player ??= $this->players->findOrCreate($account, $user->name ?: $user->login);
        foreach ($player !== null ? $games : [] as $game) {
            $this->attachGame($player, $game, $user);
        }

        return $created ? $player : null;
    }

    /** A game-only player already holding the id merges in; one owned by another account stays put. */
    private function attachGame(Player $player, IdentityRef $game, User $user): void
    {
        $holder = $this->players->resolvePlayer($game);
        if ($holder === null) {
            if ($this->players->attach($player, $game) !== null) {
                PlayerLinked::announce(new PlayerLinked($player->id, $user->id, $game->type));
            }

            return;
        }

        if ($holder->id !== $player->id && PlayerService::linkedUser($holder) === null) {
            app(PlayerMergeService::class)->merge($player, $holder, $user);
        }
    }

    /**
     * Read from the table: right after a bind the user's loaded collection does not hold the new row yet.
     *
     * @return list<IdentityRef>
     */
    private function gameLogins(User $user): array
    {
        $rows = UserSocialNetwork::query()
            ->load('socialNetwork')
            ->where('user_id', $user->id)
            ->where('socialNetwork.key', 'in', new Parameter(array_keys(self::GAME_LOGINS)))
            ->fetchAll();

        $refs = [];
        foreach ($rows as $row) {
            if (is_string($row->value) && $row->value !== '') {
                $refs[] = new IdentityRef(self::GAME_LOGINS[$row->socialNetwork->key], $row->value);
            }
        }

        return $refs;
    }

    /**
     * Take a game identity off the account. The account keeps what its player earned so far; the identity
     * starts a new player when it is seen again. Who may ask is the caller's check (the owner, or staff).
     *
     * @throws UnlinkRefused
     */
    public function unlink(User $user, int $identityId, ?User $actor = null): void
    {
        $player = $this->players->resolvePlayer(new IdentityRef(PlayerIdentity::TYPE_USER, (string) $user->id));
        $identity = $player === null ? null : PlayerIdentity::findByPK($identityId);
        if (
            $player === null
            || !$identity instanceof PlayerIdentity
            || $identity->type === PlayerIdentity::TYPE_USER
            || $identity->player->id !== $player->id
        ) {
            throw new UnlinkRefused('not_linked');
        }

        // A merged player carries several accounts: the identity may be the way into any of them.
        $accounts = $this->accounts($player, $user);
        foreach ($accounts as $account) {
            if ($this->isSignIn($account, $identity)) {
                throw new UnlinkRefused('sign_in');
            }
        }

        // Without a password or a social login an account signs in only by a link from the game.
        foreach ($accounts as $account) {
            if (
                ( $account->password ?? '' ) === ''
                && count($account->socialNetworks) === 0
                && $this->gameIdentities($player) <= 1
            ) {
                throw new UnlinkRefused('last_login');
            }
        }

        $type = $identity->type;
        $value = $identity->externalRef;
        $identity->deleteOrFail();

        $this->audit->record(
            'players.unlink',
            'player',
            $player->id,
            [
                'user_id' => $user->id,
                'identity' => $type . ':' . $value,
            ],
            $actor ?? $user,
        );

        PlayerUnlinked::announce(new PlayerUnlinked($player->id, $user->id, $type, $value));
    }

    private function isSignIn(User $user, PlayerIdentity $identity): bool
    {
        $provider = array_search($identity->type, self::GAME_LOGINS, true);
        $login = $provider === false ? null : $user->getSocialNetwork($provider)?->value;

        return (
            is_string($login)
            && $this->players->normalizeRef(new IdentityRef($identity->type, $login))?->value === $identity->externalRef
        );
    }

    /** @return list<User> */
    private function accounts(Player $player, User $user): array
    {
        $ids = array_map('intval', array_column(
            db()
                ->select('external_ref')
                ->from('player_identities')
                ->where('player_id', $player->id)
                ->where('type', PlayerIdentity::TYPE_USER)
                ->where('external_ref', '!=', (string) $user->id)
                ->fetchAll(),
            'external_ref',
        ));

        return [$user, ...array_values(array_filter(array_map(User::findByPK(...), $ids)))];
    }

    private function gameIdentities(Player $player): int
    {
        return db()
            ->select()
            ->from('player_identities')
            ->where('player_id', $player->id)
            ->where('type', '!=', PlayerIdentity::TYPE_USER)
            ->count();
    }
}
