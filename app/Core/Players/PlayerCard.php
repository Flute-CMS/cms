<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Contracts\CountsPanelSection;
use Flute\Core\Players\Contracts\PlayerCardLine;
use Flute\Core\Players\Contracts\PlayerPanelSection;
use Flute\Core\Players\Contracts\PlayerQuickAction;
use Flute\Core\Players\Contracts\PlayerTabProvider;
use Flute\Core\Players\Contracts\PreloadsPlayers;
use Flute\Core\Players\Contracts\UnseenPlayerBlock;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\CardLine;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Players\Values\PanelSection;
use Flute\Core\Players\Values\PlayerTab;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Runtime\RequestMark;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\Concerns\CollectsProviders;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * What modules show for a player outside the admin panel, cut to the viewer; a linked player shows as its account.
 */
final class PlayerCard
{
    use CollectsProviders;

    /** Wire surface that runs {@see PlayerQuickAction}s from the site. */
    public const ACTIONS_SURFACE = 'player.actions';

    /** Where an action was called from; handed to the provider with the request. */
    public const CONTEXT_KEYS = ['server_id', 'message_id', 'match_id'];

    private ?string $announcedActions = null;

    private readonly RequestMark $request;

    public function __construct(
        private readonly SurfaceRegistry $registry,
        private readonly PlayerTimeline $timeline,
    ) {
        $this->request = new RequestMark();
    }

    /**
     * @param null|callable(string): bool $can
     * @return list<Badge>
     */
    public function badges(Player $player, ?User $viewer, ?callable $can = null): array
    {
        return $this->timeline->visibleBadges([$player], false, Audience::isStaff($can ?? Audience::gate($viewer)));
    }

    /**
     * Badges of a whole list at once: providers that implement {@see PreloadsPlayers} load
     * their data for all the players in one call, the rest are asked one by one.
     *
     * @param list<Player> $players
     * @param null|callable(string): bool $can
     * @return array<int, list<Badge>> by player id
     */
    public function badgesOf(array $players, ?User $viewer, ?callable $can = null): array
    {
        $this->preload($players);

        $badges = [];
        foreach ($players as $player) {
            if (isset($player->id)) {
                $badges[$player->id] = $this->badges($player, $viewer, $can);
            }
        }

        return $badges;
    }

    /**
     * Announce a list before asking badges or lines for each of its players.
     *
     * @param list<Player> $players
     */
    public function preload(array $players): void
    {
        $this->announce($players, [SurfaceKeys::PLAYER_BADGE, SurfaceKeys::PLAYER_CARD_LINE]);
    }

    /**
     * Announce a list before building the action menu of each of its players. Repeating
     * the same list (every row of a table passes it) costs nothing.
     *
     * @param list<Player> $players
     */
    public function preloadActions(array $players): void
    {
        $list = implode(',', array_map(static fn(Player $player): int => $player->id ?? 0, $players));
        if (!$this->request->changed() && $list === $this->announcedActions) {
            return;
        }

        $this->announcedActions = $list;
        $this->announce($players, [SurfaceKeys::PLAYER_QUICK_ACTION]);
    }

    /**
     * @param list<Player> $players
     * @param list<string> $keys
     */
    private function announce(array $players, array $keys): void
    {
        $players = array_values(array_filter($players, static fn(Player $player): bool => isset($player->id)));
        if ($players === []) {
            return;
        }

        foreach ($keys as $key) {
            foreach ($this->registry->providersAs($key, PreloadsPlayers::class) as $provider) {
                try {
                    $provider->preload($players);
                } catch (Throwable $e) {
                    if (function_exists('logs')) {
                        logs()->warning(sprintf('Surface %s preload failed: %s', $key, $e->getMessage()), [
                            'provider' => $provider::class,
                        ]);
                    }
                }
            }
        }
    }

    /**
     * @param null|callable(string): bool $can
     * @param list<class-string<PlayerCardLine>> $except providers left unasked: the caller shows that fact itself
     * @return list<CardLine>
     */
    public function lines(Player $player, ?User $viewer, ?callable $can = null, array $except = []): array
    {
        $can ??= Audience::gate($viewer);
        $staff = Audience::isStaff($can);

        $lines = $this->collect(
            $this->registry,
            SurfaceKeys::PLAYER_CARD_LINE,
            PlayerCardLine::class,
            $can,
            static function (PlayerCardLine $provider) use ($player, $viewer, $staff, $except): ?CardLine {
                $line = in_array($provider::class, $except, true) ? null : $provider->provide($player, $viewer);

                return $line !== null && Audience::allows($line->visibility, false, $staff) ? $line : null;
            },
        );
        usort($lines, static fn(CardLine $a, CardLine $b): int => $a->order <=> $b->order);

        return $lines;
    }

    /**
     * Blocks modules show for a game identity that has no player here yet, in provider order.
     *
     * @param null|callable(string): bool $can
     * @return list<string>
     */
    public function unseen(IdentityRef $identity, ?User $viewer, ?callable $can = null): array
    {
        return $this->collect(
            $this->registry,
            SurfaceKeys::PLAYER_UNSEEN_BLOCK,
            UnseenPlayerBlock::class,
            $can ?? Audience::gate($viewer),
            static function (UnseenPlayerBlock $provider) use ($identity, $viewer): ?string {
                $html = $provider->provide($identity, $viewer);

                return $html === null || trim($html) === '' ? null : $html;
            },
        );
    }

    /**
     * Lists modules add to the moderator's player panel, each under its provider's permission.
     *
     * @param null|callable(string): bool $can
     * @return list<PanelSection>
     */
    public function sections(Player $player, Actor $viewer, ?callable $can = null): array
    {
        $sections = $this->collect(
            $this->registry,
            SurfaceKeys::PLAYER_PANEL_SECTION,
            PlayerPanelSection::class,
            $can ?? $viewer->can(...),
            static function (PlayerPanelSection $provider) use ($player, $viewer): ?PanelSection {
                $section = $provider->provide($player, $viewer);

                return $section === null || $section->rows === [] ? null : $section;
            },
        );
        usort($sections, static fn(PanelSection $a, PanelSection $b): int => $a->order <=> $b->order);

        return $sections;
    }

    /**
     * Name and length of each section, no rows: a section that can count itself
     * ({@see CountsPanelSection}) is asked only for that.
     *
     * @param null|callable(string): bool $can
     * @return list<PanelSection> without rows; `length()` is the size of the list
     */
    public function tallies(Player $player, Actor $viewer, ?callable $can = null): array
    {
        $sections = $this->collect(
            $this->registry,
            SurfaceKeys::PLAYER_PANEL_SECTION,
            PlayerPanelSection::class,
            $can ?? $viewer->can(...),
            static function (PlayerPanelSection $provider) use ($player, $viewer): ?PanelSection {
                $section = $provider instanceof Contracts\CountsPanelSection
                    ? $provider->tally($player, $viewer)
                    : $provider->provide($player, $viewer);

                return (
                    $section === null || $section->length() === 0
                        ? null
                        : new PanelSection(
                            $section->key,
                            $section->title,
                            [],
                            $section->allUrl,
                            $section->order,
                            $section->length(),
                        )
                );
            },
        );
        usort($sections, static fn(PanelSection $a, PanelSection $b): int => $a->order <=> $b->order);

        return $sections;
    }

    /**
     * @param null|callable(string): bool $can
     * @return list<array{tab: PlayerTab, body: string}>
     */
    public function tabs(Player $player, ?User $viewer, ?callable $can = null): array
    {
        $can ??= Audience::gate($viewer);
        $staff = Audience::isStaff($can);

        $tabs = $this->collect(
            $this->registry,
            SurfaceKeys::PLAYER_TAB,
            PlayerTabProvider::class,
            $can,
            static function (PlayerTabProvider $provider) use ($player, $staff): ?array {
                $tab = $provider->getTab($player);
                if ($tab === null || !Audience::allows($tab->visibility, false, $staff)) {
                    return null;
                }

                return ['tab' => $tab, 'body' => (string) $provider->render($player)];
            },
        );
        usort($tabs, static fn(array $a, array $b): int => $a['tab']->order <=> $b['tab']->order);

        return $tabs;
    }

    /**
     * @param null|callable(string): bool $can
     * @param bool $everyAudience the admin card: its own permission already admits staff only, and an action of `QuickAction::PLACE_ADMIN` is offered here alone
     * @return list<array{action: QuickAction, provider: PlayerQuickAction}>
     */
    public function actions(Player $player, ?User $viewer, ?callable $can = null, bool $everyAudience = false): array
    {
        $can ??= Audience::gate($viewer);
        $staff = $everyAudience || Audience::isStaff($can);
        $actor = Actor::fromUser($viewer);
        $place = $everyAudience ? QuickAction::PLACE_ADMIN : QuickAction::PLACE_STAFF;

        $actions = $this->collect(
            $this->registry,
            SurfaceKeys::PLAYER_QUICK_ACTION,
            PlayerQuickAction::class,
            $can,
            static function (PlayerQuickAction $provider) use ($player, $actor, $staff, $place): ?array {
                $action = $provider->getAction($player, $actor);

                return (
                    $action !== null
                    && in_array($action->place, [QuickAction::PLACE_ANY, $place], true)
                    && Audience::allows($action->visibility, false, $staff)
                        ? ['action' => $action, 'provider' => $provider]
                        : null
                );
            },
        );
        usort($actions, static fn(array $a, array $b): int => $a['action']->order <=> $b['action']->order);

        return $actions;
    }

    /**
     * {@see actions()} as entries of a {@see \Flute\Core\Surfaces\QuickActionSurface}.
     *
     * @param null|callable(string): bool $can
     * @return list<array{action: QuickAction, run: callable(FluteRequest): mixed}>
     */
    public function runnable(Player $player, ?User $viewer, ?callable $can = null): array
    {
        return array_map(
            static fn(array $entry): array => [
                'action' => $entry['action'],
                'run' => static fn(FluteRequest $request): mixed => $entry['provider']->handle($player, $request),
            ],
            $this->actions($player, $viewer, $can),
        );
    }
}
