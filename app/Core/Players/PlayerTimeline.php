<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Contracts\PlayerHeaderBadge;
use Flute\Core\Players\Contracts\PlayerHistoryProvider;
use Flute\Core\Players\Contracts\PlayerListColumn;
use Flute\Core\Players\Contracts\PlayerQuickAction;
use Flute\Core\Players\Contracts\PlayerTabProvider;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\CellValue;
use Flute\Core\Players\Values\ColumnDef;
use Flute\Core\Players\Values\HistoryCursor;
use Flute\Core\Players\Values\HistoryEvent;
use Flute\Core\Players\Values\PlayerTab;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * Aggregates the player card's cross-module surfaces: header badges and the
 * merged history timeline. Every module contributes through the registry;
 * the core never names a module. A provider that throws is skipped, not fatal —
 * one broken module must not blank the whole card.
 */
final class PlayerTimeline
{
    public function __construct(
        private readonly SurfaceRegistry $registry,
    ) {
    }

    /**
     * Header badges from every {@see PlayerHeaderBadge}, highest severity first.
     *
     * @return list<Badge>
     */
    public function badges(Player $player): array
    {
        $badges = [];
        foreach ($this->registry->providersAs(SurfaceKeys::PLAYER_BADGE, PlayerHeaderBadge::class) as $provider) {
            try {
                $badge = $provider->provide($player);
            } catch (Throwable $e) {
                $this->warn('badge', $provider, $e);

                continue;
            }
            if ($badge instanceof Badge) {
                $badges[] = $badge;
            }
        }

        usort($badges, static fn(Badge $a, Badge $b): int => $b->severity <=> $a->severity);

        return $badges;
    }

    /**
     * Profile status of a site account: badges of every player it maps to
     * ({@see PlayerService::playersOf()}), cut to what this viewer may see.
     *
     * @return list<Badge>
     */
    public function badgesForUser(User $user, bool $owner, bool $staff): array
    {
        return $this->visibleBadges(app(PlayerService::class)->playersOf($user), $owner, $staff);
    }

    /**
     * Badges of several players merged: filtered by visibility, deduplicated by
     * id (highest severity wins), highest severity first.
     *
     * @param list<Player> $players
     * @return list<Badge>
     */
    public function visibleBadges(array $players, bool $owner, bool $staff): array
    {
        $byId = [];
        foreach ($players as $player) {
            foreach ($this->badges($player) as $badge) {
                if (!$badge->visibleTo($owner, $staff)) {
                    continue;
                }
                if (!isset($byId[$badge->id]) || $badge->severity > $byId[$badge->id]->severity) {
                    $byId[$badge->id] = $badge;
                }
            }
        }

        $badges = array_values($byId);
        usort($badges, static fn(Badge $a, Badge $b): int => $b->severity <=> $a->severity);

        return $badges;
    }

    /**
     * One merged page of the timeline: each provider yields its own page, the
     * events are merged newest-first. Per-provider cursors round-trip so
     * "load more" resumes each source where it left off; no module re-scans from the top.
     *
     * @param array<string, string|null> $cursors source => opaque cursor
     * @return array{events: list<HistoryEvent>, cursors: array<string, string|null>, hasMore: bool}
     */
    public function events(Player $player, array $cursors = [], int $limit = 20): array
    {
        $merged = [];
        $nextCursors = [];
        $hasMore = false;

        foreach ($this->registry->providersAs(SurfaceKeys::PLAYER_HISTORY, PlayerHistoryProvider::class) as $provider) {
            $source = $provider->source();
            try {
                $page = $provider->events($player, new HistoryCursor($cursors[$source] ?? null, $limit));
            } catch (Throwable $e) {
                $this->warn('history', $provider, $e);

                continue;
            }

            foreach ($page->events as $event) {
                if ($event instanceof HistoryEvent) {
                    $merged[] = $event;
                }
            }

            $nextCursors[$source] = $page->nextCursor;
            if ($page->nextCursor !== null) {
                $hasMore = true;
            }
        }

        usort($merged, static fn(HistoryEvent $a, HistoryEvent $b): int => $b->occurredAt <=> $a->occurredAt);

        return ['events' => $merged, 'cursors' => $nextCursors, 'hasMore' => $hasMore];
    }

    /**
     * Module-contributed player-card tabs (#[PlayerTab] → PlayerTabProvider),
     * sorted by the tab's `order`. Each entry carries the tab meta and its
     * rendered body (already a string); a provider whose getTab() returns null
     * (nothing to show for this player) or whose render() throws is skipped.
     *
     * @param bool $bodies false: the tabs alone, bodies left '' (a page that loads them when opened)
     * @param ?string $only the one tab of this id
     * @return list<array{tab: PlayerTab, body: string}>
     */
    public function tabs(Player $player, bool $bodies = true, ?string $only = null): array
    {
        $tabs = [];
        foreach ($this->registry->providersAs(SurfaceKeys::PLAYER_TAB, PlayerTabProvider::class) as $provider) {
            try {
                $tab = $provider->getTab($player);
                if (!$tab instanceof PlayerTab || $only !== null && $tab->id !== $only) {
                    continue;
                }
                $body = $bodies ? $provider->render($player) : '';
            } catch (Throwable $e) {
                $this->warn('tab', $provider, $e);

                continue;
            }

            $tabs[] = ['tab' => $tab, 'body' => is_string($body) ? $body : (string) $body];
        }

        usort($tabs, static fn(array $a, array $b): int => $a['tab']->order <=> $b['tab']->order);

        return $tabs;
    }

    /**
     * Header quick actions (#[PlayerQuickAction] → PlayerQuickAction), sorted
     * by `order`. getAction() returns null when the action doesn't apply to
     * this player/actor (e.g. no permission), so it never renders a dead button.
     *
     * @return list<array{action: QuickAction, provider: string}>
     */
    public function quickActions(Player $player, Actor $actor): array
    {
        $actions = [];
        foreach ($this->registry->providersAs(
            SurfaceKeys::PLAYER_QUICK_ACTION,
            PlayerQuickAction::class,
        ) as $provider) {
            try {
                $action = $provider->getAction($player, $actor);
            } catch (Throwable $e) {
                $this->warn('quick-action', $provider, $e);

                continue;
            }
            if ($action instanceof QuickAction) {
                $actions[] = ['action' => $action, 'provider' => $provider::class];
            }
        }

        usort($actions, static fn(array $a, array $b): int => $a['action']->order <=> $b['action']->order);

        return $actions;
    }

    /**
     * Module-owned directory columns (#[PlayerColumn]), sorted by `order`, each
     * already resolved for the whole page in one provider call.
     *
     * @param list<int> $playerIds
     * @return list<array{def: ColumnDef, values: array<int, CellValue|null>}>
     */
    public function listColumns(array $playerIds): array
    {
        $columns = [];
        foreach ($this->registry->providersAs(SurfaceKeys::PLAYER_COLUMN, PlayerListColumn::class) as $provider) {
            try {
                $def = $provider->column();
                $values = $playerIds === [] ? [] : $provider->values($playerIds);
            } catch (Throwable $e) {
                $this->warn('column', $provider, $e);

                continue;
            }

            $columns[] = ['def' => $def, 'values' => $values];
        }

        usort($columns, static fn(array $a, array $b): int => $a['def']->order <=> $b['def']->order);

        return $columns;
    }

    private function warn(string $kind, object $provider, Throwable $e): void
    {
        if (function_exists('logs')) {
            logs()->warning(sprintf('Player %s provider failed: %s', $kind, $e->getMessage()), [
                'provider' => $provider::class,
            ]);
        }
    }
}
