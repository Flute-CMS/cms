<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink;

use DateTimeImmutable;
use Flute\Core\Database\Entities\LinkCode;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\ServerQuery\GameCatalog;

/**
 * Linked game accounts on the profile: identities, the pending link code and the last redemption result.
 * While a code waits, the client re-fetches this fragment so the result shows without a reload.
 */
final class ProfileLinkBlock
{
    public const FRAGMENT = 'profile-game-link';
    public const ACTION = 'gameLinkCode';
    public const CONFIRM = 'gameLinkConfirm';
    public const REJECT = 'gameLinkReject';
    public const UNLINK = 'gameLinkUnlink';

    /** How long the "linked!" result stays after a code was redeemed in game. */
    private const RESULT_WINDOW = '-5 minutes';

    public static function render(User $user): string
    {
        template()->addNamespace('gamelink', path('app/Core/Api/GameLink/Resources/views'));
        $accounts = app(LinkAccounts::class);
        $identities = $accounts->identitiesOf($user);
        $claim = app(LinkClaims::class)->pendingFor($user);
        $code = $claim === null ? $accounts->activeCode($user) : null;
        $deadline = ( $claim ?? $code )?->expiresAt->getTimestamp();

        return (string) view('gamelink::profile-link', [
            'code' => $code,
            ...( $code !== null ? self::commands() : ['commands' => [], 'offline' => false] ),
            'claim' => $claim !== null ? self::claim($claim, $user) : null,
            'deadline' => $deadline,
            'left' => $deadline !== null ? self::clock($deadline - time()) : null,
            'identities' => array_map(self::row(...), $identities),
            'result' => $code === null && $claim === null ? self::recentResult($user, $identities) : null,
        ])->render();
    }

    /**
     * What to type in game: the link command of each game the site's linked servers run, with those games' names,
     * and whether any of them lets players in without a licence.
     *
     * @return array{commands: array<string, string>, offline: bool}
     */
    private static function commands(): array
    {
        $names = GameCatalog::names();
        $games = [];
        $offline = false;
        $servers = rep(Server::class)
            ->select()
            ->where('enabled', true)
            ->where('connect_token', '!=', null)
            ->orderBy('id')
            ->fetchAll();
        foreach ($servers as $server) {
            $games[LinkChatCommand::of($server->mod)][] = (string) ( $names[$server->mod] ?? '' ) ?: $server->name;
            $offline = $offline || LinkIdentity::authMode($server) !== LinkIdentity::MODE_ONLINE;
        }

        return [
            'commands' => $games !== []
                ? array_map(static fn(array $list): string => implode(', ', array_unique($list)), $games)
                : ['/link' => __('gamelink.profile.cmd_minecraft'), '!link' => __('gamelink.profile.cmd_source')],
            'offline' => $offline,
        ];
    }

    /** `m:ss`, the same format profile-edit.js ticks down client-side. */
    private static function clock(int $seconds): string
    {
        $seconds = max(0, $seconds);

        return intdiv($seconds, 60) . ':' . str_pad((string) ( $seconds % 60 ), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Both sides of the pending merge for the confirmation card.
     *
     * @return array<string, mixed>
     */
    private static function claim(LinkCode $claim, User $user): array
    {
        $identity = new PlayerIdentity();
        $identity->type = (string) $claim->identity_type;
        $identity->externalRef = (string) $claim->identity_value;
        $identity->meta = $claim->identity_name !== null ? ['name' => $claim->identity_name] : null;
        $preview = $claim->preview ?? [];
        $date = static fn(mixed $iso): ?string => is_string($iso) && $iso !== ''
            ? ( new DateTimeImmutable($iso) )->format('d.m.Y')
            : null;

        return [
            'id' => $claim->id,
            'code' => $claim->code,
            'conflict' => $claim->conflict,
            'game' => self::row($identity),
            'server' => $preview['server'] ?? null,
            'known' => isset($preview['player']),
            'first_seen' => $date($preview['player']['first_seen'] ?? null),
            'last_seen' => $date($preview['player']['last_seen'] ?? null),
            'deliveries' => (int) ( $preview['deliveries'] ?? 0 ),
            'lines' => (array) ( $preview['lines'] ?? [] ),
            'site' => [
                'name' => $user->name,
                'login' => $user->login,
                'balance' => rtrim(rtrim(number_format((float) $user->balance, 2, '.', ' '), '0'), '.'),
                'currency' => (string) config('lk.currency_view', ''),
            ],
        ];
    }

    /** @return array{id: ?int, icon: string, title: string, type: ?string, ref: string, url: ?string} */
    private static function row(PlayerIdentity $identity): array
    {
        $key = 'gamelink.profile.types.' . $identity->type;
        $type = __($key);
        if ($type === $key) {
            $type = ucfirst(str_replace('_', ' ', $identity->type));
        }

        // In-game nickname, remembered at link time (older links have none).
        $name = trim((string) ( $identity->meta['name'] ?? '' ));

        return [
            'id' => $identity->id ?? null,
            'icon' => match ($identity->type) {
                PlayerIdentity::TYPE_STEAM => 'si.brands.steam',
                PlayerIdentity::TYPE_MINECRAFT, PlayerIdentity::TYPE_MINECRAFT_OFFLINE => 'sl.linear.box',
                default => 'sl.linear.gamepad',
            },
            'title' => $name !== '' ? $name : $type,
            'type' => $name !== '' ? $type : null,
            'ref' => $identity->externalRef,
            'url' => $identity->type === PlayerIdentity::TYPE_STEAM
                ? 'https://steamcommunity.com/profiles/' . rawurlencode($identity->externalRef)
                : null,
        ];
    }

    /**
     * A claim confirmed in the last few minutes → what happened: plain link, or a
     * game profile with history that became part of the account (per the claim's preview).
     * Only the latest code counts: a rejection after a link must not show "linked".
     *
     * @param list<PlayerIdentity> $identities
     * @return array{merged: ?string}|null
     */
    private static function recentResult(User $user, array $identities): ?array
    {
        $last = LinkCode::query()->where('user_id', $user->id)->orderBy('id', 'DESC')->fetchOne();

        if (
            !$last instanceof LinkCode
            || $last->usedAt === null
            || $last->usedAt <= new DateTimeImmutable(self::RESULT_WINDOW)
            || $identities === []
        ) {
            return null;
        }

        // Confirmed on the site (not "already yours" at claim time) and the game side had history.
        $merged = $last->claimedAt !== null && $last->usedAt > $last->claimedAt && isset($last->preview['player']);

        return [
            'merged' => $merged
                ? trim((string) ( $last->identity_name ?? $last->preview['player']['name'] ?? '' ))
                : null,
        ];
    }
}
