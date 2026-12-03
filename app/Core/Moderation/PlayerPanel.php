<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Controllers\PlayerPageController;
use Flute\Core\Players\PlayerCard;
use Flute\Core\Players\PlayerPresence;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Presence\PresenceLedger;
use Flute\Core\Players\Presence\PresenceSummary;
use Flute\Core\Players\Surfaces\PlaytimeCardLine;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\CardLine;
use Flute\Core\Players\Values\PanelSection;
use Flute\Core\Players\Values\QuickAction;

/**
 * What a moderator sees about a player beside a queue item or a roster row; modules add to the player card.
 */
final class PlayerPanel
{
    private const SESSIONS = 5;

    public function __construct(
        private readonly PlayerPresence $presence,
        private readonly PlayerCard $card,
        private readonly PresenceSummary $summary,
    ) {
    }

    /**
     * @return array{
     *     player: Player,
     *     name: string,
     *     account: ?User,
     *     url: string,
     *     adminUrl: ?string,
     *     ids: list<array{label: string, value: string}>,
     *     links: list<QuickAction>,
     *     steamId: ?string,
     *     server: ?string,
     *     played: int,
     *     firstSeen: ?DateTimeImmutable,
     *     lastSeen: ?DateTimeImmutable,
     *     sessions: list<array{server: string, at: DateTimeImmutable, seconds: int, running: bool}>,
     *     lines: list<CardLine>,
     *     badges: list<Badge>,
     *     sections: list<PanelSection>
     * }
     */
    public function of(Player $player, Actor $actor): array
    {
        $viewer = $actor->user();

        $ids = [];
        $steamId = null;
        // Read once and left on the player: the card lines look their identity up there.
        if ($player->identities === []) {
            $player->identities = [...PlayerIdentity::findAll(['player_id' => $player->id])];
        }
        $account = PlayerService::linkedUser($player);
        foreach ($player->identities as $identity) {
            if ($identity->type === PlayerIdentity::TYPE_STEAM) {
                $steamId ??= $identity->externalRef;
            }
            if (isset(PlayerPageController::PUBLIC_TYPES[$identity->type])) {
                $ids[] = [
                    'label' => PlayerPageController::PUBLIC_TYPES[$identity->type],
                    'value' => $identity->externalRef,
                ];
            }
        }

        $sessions = $this->presence->sessions($player, self::SESSIONS);
        $play = $this->summary->of($player->id);
        $current = $play['server'];
        $names = self::serverNames([...array_map(static fn($s): int => $s->server_id, $sessions), (int) $current]);
        $now = time();
        $url = $account instanceof User && $account->profileOpensForViewer()
            ? 'profile/' . $account->getUrl()
            : 'players/' . $player->id;
        $adminUrl = $actor->can('admin') && Audience::isStaff($actor->can(...)) ? 'admin/players/' . $player->id : null;

        return [
            'player' => $player,
            'name' => self::name($player),
            'account' => $account,
            'url' => (string) url($url),
            'adminUrl' => $adminUrl === null ? null : (string) url($adminUrl),
            'ids' => $ids,
            'links' => array_values(array_filter([
                new QuickAction('site', 'staff.player.page', 'sl.linear.user', url: '/' . $url),
                $steamId === null
                    ? null
                    : new QuickAction(
                        'steam',
                        'staff.player.steam',
                        'sl.linear.square-arrow-right-up',
                        url: 'https://steamcommunity.com/profiles/' . rawurlencode($steamId),
                    ),
                $adminUrl === null
                    ? null
                    : new QuickAction('admin', 'staff.player.admin_card', 'sl.linear.user-id', url: '/' . $adminUrl),
            ])),
            'steamId' => $steamId,
            'server' => $current === null ? null : $names[$current] ?? '#' . $current,
            'played' => $play['played'],
            'firstSeen' => $play['first'],
            'lastSeen' => $play['last'] ?? $player->lastSeenAt,
            'sessions' => array_map(static fn($session): array => [
                'server' => $names[$session->server_id] ?? '#' . $session->server_id,
                'at' => $session->startedAt->setTimezone(PresenceLedger::siteZone()),
                'seconds' => $session->endedAt === null
                    ? max(0, $now - $session->startedAt->getTimestamp())
                    : $session->seconds,
                'running' => $session->endedAt === null,
            ], $sessions),
            // Play time has its own rows here; the card's summary line would say it twice.
            'lines' => $this->card->lines($player, $viewer, except: [PlaytimeCardLine::class]),
            'badges' => $this->card->badges($player, $viewer),
            'sections' => $this->card->sections($player, $actor),
        ];
    }

    public static function name(Player $player): string
    {
        return $player->name !== null && $player->name !== ''
            ? $player->name
            : __('profile.player.title') . ' #' . $player->id;
    }

    public static function duration(int $seconds): string
    {
        return PlaytimeCardLine::duration(max(0, $seconds));
    }

    /** How long ago or how long left, for a list: whole days from two days on, never "0 min". */
    public static function age(int $seconds): string
    {
        $seconds = max(0, $seconds);
        if ($seconds >= ( 2 * 86400 )) {
            return __('staff.age.days', ['d' => intdiv($seconds, 86400)]);
        }

        return (
            $seconds >= 3600 && intdiv($seconds % 3600, 60) === 0
                ? __('staff.age.hours', ['h' => intdiv($seconds, 3600)])
                : self::duration($seconds)
        );
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    private static function serverNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }

        $names = [];
        foreach (Server::query()->where('id', 'IN', new Parameter($ids))->fetchAll() as $server) {
            $names[$server->id] = $server->name;
        }

        return $names;
    }
}
