<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Surfaces;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Contracts\PlayerCardLine;
use Flute\Core\Players\PlayerPresence;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\CardLine;
use Flute\Core\Services\SteamService;

/**
 * Staff-only Steam line: parts Steam does not give are left out; a closed profile says so.
 * Absent without a Steam identity or a Steam answer; only a staff viewer triggers the lookups.
 */
final class SteamAccountCardLine implements PlayerCardLine
{
    private const PROFILE_PUBLIC = 3;

    public function __construct(
        private readonly SteamService $steam,
        private readonly PlayerPresence $presence,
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

        // Asked first (and answered from the request's own memory inside line()): without
        // a Steam answer there is no line, so the player's servers are not read for nothing.
        return $this->steam->summary($steamId) === null ? null : $this->line($steamId, $this->appId($player));
    }

    /**
     * Three requests to Steam at most on a cold cache, one for a closed profile, none on a warm one.
     *
     * @param ?int $appId the game whose hours are shown; null = no hours
     */
    public function line(string $steamId, ?int $appId): ?CardLine
    {
        $summary = $this->steam->summary($steamId);
        if ($summary === null) {
            return null;
        }

        $parts = [];
        if (is_numeric($summary['timecreated'] ?? null)) {
            $parts[] = __('gamelink.steam_account.created', ['date' => date('m.Y', (int) $summary['timecreated'])]);
        }

        if ((int) ( $summary['communityvisibilitystate'] ?? 0 ) !== self::PROFILE_PUBLIC) {
            $parts[] = __('gamelink.steam_account.hidden');
        } else {
            $level = $this->steam->level($steamId);
            if ($level !== null) {
                $parts[] = __('gamelink.steam_account.level', ['level' => $level]);
            }

            $minutes = $appId === null ? null : $this->steam->playtimeMinutes($steamId, $appId);
            if ($minutes !== null) {
                $parts[] = __('gamelink.steam_account.hours', ['hours' => intdiv($minutes, 60)]);
            }
        }

        return $parts === []
            ? null
            : new CardLine(
                __('gamelink.steam_account.label'),
                implode(' · ', $parts),
                icon: 'si.brands.steam',
                order: 29,
                visibility: Audience::STAFF,
            );
    }

    /** The Steam app of the server the player spent the most time on; a server's game key is its app id. */
    private function appId(Player $player): ?int
    {
        $longest = $this->presence->servers($player)[0] ?? null;
        $mod = $longest === null ? '' : (string) ( Server::findByPK($longest->server_id)->mod ?? '' );

        return ctype_digit($mod) ? (int) $mod : null;
    }
}
