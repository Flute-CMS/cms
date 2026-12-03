<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Surfaces;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Integrations\Steam\SteamBans;
use Flute\Core\Players\Contracts\PlayerCardLine;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\CardLine;
use Flute\Core\Services\SteamService;

/**
 * Staff-only Steam bans line; absent without a Steam identity or a Steam answer; only staff trigger the lookup.
 */
final class SteamBansCardLine implements PlayerCardLine
{
    public function __construct(
        private readonly SteamService $steam,
    ) {
    }

    public function provide(Player $player, ?User $viewer): ?CardLine
    {
        if ($viewer === null || !Audience::isStaff(Audience::gate($viewer))) {
            return null;
        }
        $steamId = $player->identityOf(PlayerIdentity::TYPE_STEAM)?->externalRef;
        if ($steamId === null || $steamId === '') {
            return null;
        }

        $bans = $this->steam->playerBans([$steamId])[$steamId] ?? null;
        if (!$bans instanceof SteamBans) {
            return null;
        }

        return new CardLine(
            __('gamelink.steam_bans.label'),
            self::summary($bans),
            icon: 'sl.linear.shield-warning',
            order: 30,
            visibility: Audience::STAFF,
        );
    }

    public static function summary(SteamBans $bans): string
    {
        $parts = [];
        if ($bans->vacBans > 0 || $bans->vacBanned) {
            $parts[] = __('gamelink.steam_bans.vac', ['count' => max(1, $bans->vacBans)]);
        }
        if ($bans->gameBans > 0) {
            $parts[] = __('gamelink.steam_bans.game', ['count' => $bans->gameBans]);
        }
        if ($bans->communityBanned) {
            $parts[] = __('gamelink.steam_bans.community');
        }
        if ($bans->economyBan !== '' && $bans->economyBan !== 'none') {
            $parts[] = __('gamelink.steam_bans.economy');
        }
        if ($parts === []) {
            return __('gamelink.steam_bans.none');
        }
        if ($bans->vacBans > 0 || $bans->gameBans > 0) {
            $parts[] = __('gamelink.steam_bans.last', ['days' => $bans->daysSinceLastBan]);
        }

        return implode(' · ', $parts);
    }
}
